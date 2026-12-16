@extends('warehouse::pdf.layout')

@php
    $docTitle = 'گزارش جامع موجودی و ارزش‌گذاری به تفکیک دسته‌بندی کالاها';
    $docSubtitle = $warehouseName
        ? ('محدوده گزارش: ' . $warehouseName)
        : 'گزارش تجمیعی کلیه انبارها — آمار دسته‌های اصلی و زیردسته‌ها';
    $docCode = $categories->count() . ' دسته اصلی';
    $fmt = fn($val) => rtrim(rtrim(number_format((float)$val, 2), '0'), '.') ?: '0';
@endphp

@section('pdf_content')
    <div class="info-grid">
        <div class="info-cell">
            <div class="info-label">تنوع کل اقلام</div>
            <div class="info-value">{{ number_format($grandTotals['total_items_count']) }} قلم</div>
        </div>
        <div class="info-cell">
            <div class="info-label">جمع کل موجودی فیزیکی</div>
            <div class="info-value">{{ $fmt($grandTotals['total_units_in_stock']) }} واحد</div>
        </div>
        <div class="info-cell">
            <div class="info-label">ارزش بهای تمام‌شده خرید</div>
            <div class="info-value">{{ number_format($grandTotals['total_cost_value']) }} ریال</div>
        </div>
        <div class="info-cell">
            <div class="info-label">ارزش موجودی به نرخ روز</div>
            <div class="info-value">{{ number_format($grandTotals['total_market_value']) }} ریال</div>
        </div>
        <div class="info-cell">
            <div class="info-label">هشدارهای کسری کل</div>
            <div class="info-value">{{ number_format($grandTotals['critical_stock_count']) }} بحرانی / {{ number_format($grandTotals['reorder_stock_count']) }} سفارش</div>
        </div>
    </div>

    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 4%;">#</th>
                <th style="width: 24%;">دسته / زیردسته</th>
                <th style="width: 8%;">کد</th>
                <th style="width: 8%;">تنوع کالا</th>
                <th style="width: 10%;">موجودی فیزیکی</th>
                <th style="width: 14%;">ارزش خرید (ریال)</th>
                <th style="width: 14%;">ارزش نرخ روز (ریال)</th>
                <th style="width: 8%;">سهم ارزش</th>
                <th style="width: 10%;">وضعیت هشدار</th>
            </tr>
        </thead>
        <tbody>
            @php $rowNum = 0; @endphp
            @forelse($categories as $cat)
                @php
                    $rowNum++;
                    $cStats = $categoryMetrics[(int)$cat->id] ?? [
                        'total_items_count' => 0,
                        'total_units_in_stock' => 0,
                        'total_cost_value' => 0,
                        'total_market_value' => 0,
                        'value_share_percent' => 0,
                        'critical_stock_count' => 0,
                        'reorder_stock_count' => 0,
                    ];
                @endphp
                <tr style="background: #f3f4f6;">
                    <td class="bold">{{ $rowNum }}</td>
                    <td class="text-right bold">{{ $cat->name }}</td>
                    <td><span class="ltr">{{ $cat->code ?: '—' }}</span></td>
                    <td class="bold">{{ number_format($cStats['total_items_count']) }}</td>
                    <td class="bold">{{ $fmt($cStats['total_units_in_stock']) }}</td>
                    <td class="bold">{{ number_format($cStats['total_cost_value']) }}</td>
                    <td class="bold">{{ number_format($cStats['total_market_value']) }}</td>
                    <td class="bold">{{ $cStats['value_share_percent'] }}%</td>
                    <td>
                        @if($cStats['critical_stock_count'] > 0 || $cStats['reorder_stock_count'] > 0)
                            {{ $cStats['critical_stock_count'] }} بحرانی / {{ $cStats['reorder_stock_count'] }} سفارش
                        @else
                            مطلوب
                        @endif
                    </td>
                </tr>

                @foreach($cat->children as $sub)
                    @php
                        $sStats = $categoryMetrics[(int)$sub->id] ?? [
                            'total_items_count' => 0,
                            'total_units_in_stock' => 0,
                            'total_cost_value' => 0,
                            'total_market_value' => 0,
                            'value_share_percent' => 0,
                            'critical_stock_count' => 0,
                            'reorder_stock_count' => 0,
                        ];
                    @endphp
                    <tr>
                        <td>—</td>
                        <td class="text-right" style="padding-right: 18px;">↳ {{ $sub->name }}</td>
                        <td><span class="ltr">{{ $sub->code ?: '—' }}</span></td>
                        <td>{{ number_format($sStats['total_items_count']) }}</td>
                        <td>{{ $fmt($sStats['total_units_in_stock']) }}</td>
                        <td>{{ number_format($sStats['total_cost_value']) }}</td>
                        <td>{{ number_format($sStats['total_market_value']) }}</td>
                        <td>{{ $sStats['value_share_percent'] }}%</td>
                        <td>
                            @if($sStats['critical_stock_count'] > 0 || $sStats['reorder_stock_count'] > 0)
                                {{ $sStats['critical_stock_count'] }} بحرانی / {{ $sStats['reorder_stock_count'] }} سفارش
                            @else
                                مطلوب
                            @endif
                        </td>
                    </tr>
                @endforeach
            @empty
                <tr>
                    <td colspan="9">هیچ دسته‌بندی ثبت نشده است.</td>
                </tr>
            @endforelse

            @if(($uncategorizedStats['total_items_count'] ?? 0) > 0)
                <tr>
                    <td>—</td>
                    <td class="text-right bold">اقلام بدون دسته‌بندی</td>
                    <td>—</td>
                    <td>{{ number_format($uncategorizedStats['total_items_count']) }}</td>
                    <td>{{ $fmt($uncategorizedStats['total_units_in_stock']) }}</td>
                    <td>{{ number_format($uncategorizedStats['total_cost_value']) }}</td>
                    <td>{{ number_format($uncategorizedStats['total_market_value']) }}</td>
                    <td>—</td>
                    <td>{{ $uncategorizedStats['critical_stock_count'] }} بحرانی</td>
                </tr>
            @endif
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3" class="text-right">جمع کل انبار:</td>
                <td>{{ number_format($grandTotals['total_items_count']) }} قلم</td>
                <td>{{ $fmt($grandTotals['total_units_in_stock']) }}</td>
                <td>{{ number_format($grandTotals['total_cost_value']) }} ریال</td>
                <td>{{ number_format($grandTotals['total_market_value']) }} ریال</td>
                <td>100%</td>
                <td>{{ $grandTotals['critical_stock_count'] }} بحرانی</td>
            </tr>
        </tfoot>
    </table>

    <div class="signatures-grid">
        <div class="sig-box">
            <div class="sig-title">مسئول انبار</div>
            <div>نام و امضا</div>
        </div>
        <div class="sig-box">
            <div class="sig-title">واحد مالی و حسابداری</div>
            <div>تأیید ارزش‌گذاری</div>
        </div>
        <div class="sig-box">
            <div class="sig-title">مدیریت مجموعه</div>
            <div>تأیید نهایی</div>
        </div>
    </div>
@endsection
