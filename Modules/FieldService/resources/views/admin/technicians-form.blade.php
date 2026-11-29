@extends('layouts.user')

@section('title', $technicianId ? 'ویرایش اطلاعات تکنسین' : 'ثبت تکنسین جدید')

@section('content')
<div class="space-y-4 font-sans">
    @livewire('fieldservice::technician-form', ['technicianId' => $technicianId])
</div>
@endsection
