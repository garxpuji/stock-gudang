@extends('layouts.app')

@section('title', 'Master stok teknisi')

@section('content')
<div class="field-module">
    <h1>Master stok teknisi</h1>
    <nav class="field-tabs" aria-label="Master stok teknisi">
        @foreach($tabs as $key => $label)
            <a href="{{ route('field-master.index', ['tab' => $key]) }}" @if($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @include('field-master.'.$tab)
    {{ $rows->links() }}
</div>
@endsection
