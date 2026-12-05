@extends('layouts.campo')
@section('title', 'Minhas contribuições')
@section('page-title', 'Minhas contribuições')
@include('associate._campo')
@section('content')
<main class="member-page">
    @include('associate._heading', ['headingTitle' => 'Minhas contribuições', 'headingIcon' => 'ph-hand-coins', 'headingDescription' => 'Mensalidades e contribuições com prazo definido.'])
    <x-contributions.charges :charges="$charges" />
</main>
@endsection
