@extends('layouts.user')

@section('title', $categoryId ? 'ویرایش خدمت فنی' : 'تعریف خدمت فنی جدید')

@section('content')
<div class="space-y-4 font-sans">
    @livewire('fieldservice::category-form', ['categoryId' => $categoryId])
</div>
@endsection
