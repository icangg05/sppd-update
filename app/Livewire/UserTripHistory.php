<?php

namespace App\Livewire;

use App\Models\SppdRequest;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Kartu "Riwayat Perjalanan Dinas" di halaman Detail Pegawai (master.users.show).
 *
 * Pencarian dan dua pagination (pelaksana utama / pengikut) berjalan lewat Livewire tanpa memuat
 * ulang halaman. Nama parameter URL sama dengan versi lama (search_trip, page_pelaksana,
 * page_pengikut) sehingga tautan yang sudah tersebar tetap berlaku.
 */
class UserTripHistory extends Component
{
  use WithPagination;

  private const PER_PAGE = 5;

  #[Locked]
  public int $userId;

  #[Url(as: 'search_trip', except: '')]
  public string $search = '';

  // Permintaan update Livewire tidak melewati middleware role rute induk, jadi aksesnya dicek di sini.
  public function boot(): void
  {
    abort_unless(auth()->user()?->hasAnyRole(['super_admin', 'admin_opd']), 403);
  }

  public function updatedSearch(): void
  {
    $this->resetPage('page_pelaksana');
    $this->resetPage('page_pengikut');
  }

  public function render()
  {
    $tripsAsPelaksana = $this->tripsQuery()
      ->where('user_id', $this->userId)
      ->paginate(self::PER_PAGE, pageName: 'page_pelaksana');

    $tripsAsFollower = $this->tripsQuery()
      ->whereHas('followers', fn (Builder $q) => $q->where('user_id', $this->userId))
      ->paginate(self::PER_PAGE, pageName: 'page_pengikut');

    return view('livewire.user-trip-history', compact('tripsAsPelaksana', 'tripsAsFollower'));
  }

  private function tripsQuery(): Builder
  {
    $search = trim($this->search);

    return SppdRequest::with(['user.department', 'budget', 'category', 'destinations.province', 'destinations.regency'])
      ->when($search !== '', function (Builder $query) use ($search) {
        $query->where(function (Builder $q) use ($search) {
          $q->where('purpose', 'like', "%{$search}%")
            ->orWhere('document_number', 'like', "%{$search}%")
            ->orWhereHas('destinations.province', fn (Builder $pq) => $pq->where('name', 'like', "%{$search}%"))
            ->orWhereHas('destinations.regency', fn (Builder $rq) => $rq->where('name', 'like', "%{$search}%"))
            ->orWhereHas('destinations', function (Builder $dq) use ($search) {
              $dq->where('country', 'like', "%{$search}%")
                ->orWhere('city', 'like', "%{$search}%");
            });
        });
      })
      ->orderBy('start_date', 'desc');
  }
}
