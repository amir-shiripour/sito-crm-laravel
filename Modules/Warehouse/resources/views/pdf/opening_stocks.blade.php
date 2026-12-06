@extends('warehouse::pdf.layout')

@php
    $docTitle = 'گزارش رسمی موجودی اول دوره به تفکیک انبارها و انبارک‌ها';
    $docSubtitle = 'فهرست پارت‌های موجودی اول دوره، انبار مستقر، مقدار اولیه، باقیمانده و ارزش ریالی';
    $docCode = $summary['lots_count'] . ' پارت اول دوره';
    $fmt = fn($n) => number_format((float)$n, (float)$n == (int)$n ? 0 : 2);
@endphp

@section('pdf_content')
    <div class="info-grid">
        <div class="info-cell">
            <div class="info-label">تنوع اقلام دارای اول دوره</div>
            <div class="info-value">{{ number_format($summary['items_count']) }} قلم</div>
        </div>
        <div class="info-cell">
            <div class="info-label">تعداد پارت‌ها / انبارها</div>
            <div class="info-value">{{ number_format($summary['lots_count']) }} پارت در {{ number_format($summary['warehouses_count']) }} انبار</div>
        </div>
        <div class="info-cell">
            <div class="info-label">جمع تعداد اولیه</div>
            <div class="info-value">{{ $fmt($summary['total_initial_qty']) }} واحد</div>
        </div>
        <div class="info-cell">
            <div class="info-label">جمع باقیمانده فعلی</div>
            <div class="info-value">{{ $fmt($summary['total_remaining_qty']) }} واحد</div>
        </div>
        <div class="info-cell">
            <div class="info-label">ارزش کل اول دوره</div>
            <div class="info-value">{{ number_format($summary['total_value']) }} ریال</div>
        </div>
    </div>

    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 4%;">#</th>
                <th style="width: 13%;">کد کالا (SKU)</th>
                <th style="width: 24%;">نام کالا</th>
                <th style="width: 14%;">انبار / انبارک</th>
                <th style="width: 11%;">کد پارت</th>
                <th style="width: 8%;">مقدار اولیه</th>
                <th style="width: 8%;">باقیمانده</th>
                <th style="width: 9%;">فی (ریال)</th>
                <th style="width: 9%;">ارزش کل (ریال)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($batches as $idx => $batch)
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td class="bold"><span class="ltr">{{ $batch->item?->code ?? '—' }}</span></td>
                    <td class="text-right bold">{{ $batch->item?->name ?? '—' }}</td>
                    <td>{{ $batch->warehouse?->name ?? '—' }}</td>
                    <td><span class="ltr">{{ $batch->batch_code }}</span></td>
                    <td class="bold">{{ $fmt($batch->initial_quantity) }}</td>
                    <td>{{ $fmt($batch->remaining_quantity) }}</td>
                    <td>{{ number_format((float)$batch->unit_purchase_price) }}</td>
                    <td class="bold">{{ number_format((float)$batch->initial_quantity * (float)$batch->unit_purchase_price) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="9">هیچ پارت موجودی اول دوره‌ای ثبت نشده است.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
@endsection
