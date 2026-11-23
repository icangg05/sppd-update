@if ($paginator->hasPages())
	@include('vendor.pagination.partials.compact', ['livewire' => false])
@endif
