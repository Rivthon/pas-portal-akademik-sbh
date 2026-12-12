@extends(isset($groups) ? 'layouts.mahasiswa' : 'layouts.dosen')
@section('title', 'KKN Gizi–Farmasi')
@section('content')
<h4>KKN Gizi–Farmasi</h4>
@include('kkn.alerts')
<div class="card list-group list-group-flush">
    @forelse(($groups ?? $periods) as $item)
        <a class="list-group-item list-group-item-action py-3" href="{{ isset($groups) ? route('mahasiswa.kkn.group', $item->id) : route('dosen.kkn.period', $item->id) }}">
            <strong>{{ $item->nama }}</strong><small class="d-block text-muted">{{ isset($groups) ? $item->periode.' · '.$item->lokasi : $item->mulai.' – '.$item->selesai }}</small>
        </a>
    @empty
        <div class="list-group-item text-muted">Belum ada penugasan KKN untuk akun Anda.</div>
    @endforelse
</div>
@isset($periods)<div class="mt-3">{{ $periods->links('pagination::bootstrap-5') }}</div>@endisset
@endsection
