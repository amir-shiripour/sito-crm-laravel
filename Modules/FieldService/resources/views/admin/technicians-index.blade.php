@extends('layouts.user')

@section('title', 'تکنسین ها')

@section('content')
<div class="space-y-4 font-sans">
    @livewire('fieldservice::technicians-manager')
</div>
@endsection
