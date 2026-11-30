<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Verifikasi token Cloudflare Turnstile di sisi server.
 *
 * Aktif hanya bila site key dan secret key sama-sama terisi, sehingga
 * lingkungan tanpa kunci tetap bisa login.
 */
class TurnstileService
{
  private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

  /** Skrip widget (render eksplisit); dipakai halaman login, termasuk saat dimuat ulang karena gagal. */
  public const SCRIPT_URL = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';

  /**
   * Kunci uji resmi Cloudflare yang selalu lolos (site key terlihat/tak terlihat + secret).
   * Dengan pasangan ini Turnstile hanya pura-pura, jadi widget disimulasikan di browser.
   */
  private const ALWAYS_PASS_SITE_KEYS = ['1x00000000000000000000AA', '1x00000000000000000000BB'];

  private const ALWAYS_PASS_SECRET_KEY = '1x0000000000000000000000000000000AA';

  /** Token yang dihasilkan widget dengan site key uji (sama seperti keluaran Cloudflare). */
  public const DUMMY_TOKEN = 'XXXX.DUMMY.TOKEN.XXXX';

  /** Alasan verify() terakhir gagal: token ditolak, atau Cloudflare tidak bisa dihubungi (gangguan jaringan). */
  public const FAILURE_REJECTED = 'rejected';

  public const FAILURE_UNREACHABLE = 'unreachable';

  /** Jeda sebelum mencoba ulang siteverify (ms): gangguan jaringan sesaat tidak langsung menolak login. */
  private const RETRY_DELAYS_MS = [300, 1000];

  public ?string $failure = null;

  /** Site key untuk widget, atau null bila Turnstile tidak aktif. */
  public function siteKey(): ?string
  {
    $siteKey = config('services.turnstile.site_key');

    return filled($siteKey) && filled(config('services.turnstile.secret_key')) ? $siteKey : null;
  }

  public function enabled(): bool
  {
    return $this->siteKey() !== null;
  }

  /**
   * Kunci uji "selalu lolos" terpasang: skrip Cloudflare tidak dimuat, centang langsung
   * terverifikasi, dan token tidak dikirim ke siteverify. Kunci produksi tidak terpengaruh.
   */
  public function simulated(): bool
  {
    return in_array($this->siteKey(), self::ALWAYS_PASS_SITE_KEYS, true)
      && config('services.turnstile.secret_key') === self::ALWAYS_PASS_SECRET_KEY;
  }

  /**
   * Periksa token ke Cloudflare. Token hanya bisa diverifikasi sekali.
   *
   * `remoteip` sengaja tidak dikirim: opsional, dan di balik proxy IP yang
   * terbaca bisa keliru sehingga token sah malah ditolak.
   *
   * Cloudflare tidak terjangkau dianggap tidak lolos: login ditolak, bukan dilewatkan. Gangguan sesaat
   * (koneksi putus, server Cloudflare 5xx) dicoba ulang dua kali dulu; bila tetap gagal, $failure =
   * FAILURE_UNREACHABLE agar pengguna tahu masalahnya jaringan, bukan centangnya.
   */
  public function verify(string $token): bool
  {
    $this->failure = null;

    if ($token === '') {
      $this->failure = self::FAILURE_REJECTED;

      return false;
    }

    // Secret uji pasti menerima token dummy; tak perlu bolak-balik ke Cloudflare.
    if ($this->simulated()) {
      $this->failure = $token === self::DUMMY_TOKEN ? null : self::FAILURE_REJECTED;

      return $this->failure === null;
    }

    try {
      $response = Http::asForm()
        ->connectTimeout(5)
        ->timeout(10)
        ->retry(self::RETRY_DELAYS_MS, when: fn ($e) => $e instanceof ConnectionException
          || ($e instanceof RequestException && $e->response->serverError()), throw: false)
        ->post(self::VERIFY_URL, [
          'secret' => config('services.turnstile.secret_key'),
          'response' => $token,
        ]);
    } catch (ConnectionException $e) {
      Log::warning('TurnstileService: Cloudflare tidak dapat dihubungi.', ['error' => $e->getMessage()]);
      $this->failure = self::FAILURE_UNREACHABLE;

      return false;
    }

    if ($response->json('success') === true) {
      return true;
    }

    $errors = (array) $response->json('error-codes', []);
    // Server Cloudflare bermasalah (5xx, atau internal-error yang menurut Cloudflare boleh dicoba lagi).
    $this->failure = $response->serverError() || in_array('internal-error', $errors, true)
      ? self::FAILURE_UNREACHABLE
      : self::FAILURE_REJECTED;
    Log::warning('TurnstileService: Token ditolak.', ['status' => $response->status(), 'errors' => $errors]);

    return false;
  }
}
