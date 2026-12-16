@extends('warehouse::pdf.layout')

@php
    $docTitle = 'گزارش رسمی موجودی و آمار دسته‌بندی: ' . $category->full_name;
    $filterBits = [];
    if (!empty($warehouseName)) {
        $filterBits[] = 'انبار: ' . $warehouseName;
    }
    if (!empty($brand)) {
        $filterBits[] = 'برند: ' . $brand;
    }
    if (!empty($status)) {
        $filterBits[] = 'وضعیت: ' . match ($status) {
            'critical' => 'کسری بحرانی',
            'reorder' => 'نیاز به سفارش',
            'adequate' => 'مطلوب',
            'zero' => 'ناموجود',
            default => $status,
        };
    }
    if (!empty($search)) {
        $filterBits[] = 'جستجو: ' . $search;
    }
    $docSubtitle = !empty($filterBits)
        ? ('فیلترهای گزارش: ' . implode(' | ', $filterBits))
        : 'آمار موجودی، ارزش ریالی، توزیع انبارها، برندها و فهرست کامل اقلام دسته';
    $docCode = count($items) . ' قلم کالا';
    $fmt = fn($val) => rtrim(rtrim(number_format((float)$val, 2), '0'), '.') ?: '0';
    $m = $filteredMetrics;
    $mv = $report['movement_30d'];
@endphp

@section('pdf_content')
    <div class="info-grid">
        <div class="info-cell">
            <div class="info-label">تنوع اقلام</div>
            <div class="info-value">{{ number_format($m['total_items_count']) }} قلم ({{ number_format($m['in_stock_items_count']) }} موجود)</div>
        </div>
        <div class="info-cell">
            <div class="info-label">موجودی فیزیکی کل</div>
            <div class="info-value">{{ $fmt($m['total_units_in_stock']) }} واحد</div>
        </div>
        <div class="info-cell">
            <div class="info-label">بهای تمام‌شده خرید</div>
            <div class="info-value">{{ number_format($m['total_cost_value']) }} ریال</div>
        </div>
        <div class="info-cell">
            <div class="info-label">ارزش به نرخ روز</div>
            <div class="info-value">{{ number_format($m['total_market_value']) }} ریال</div>
        </div>
        <div class="info-cell">
            <div class="info-label">خرید / مصرف ۳۰ روزه</div>
            <div class="info-value">ورود {{ $fmt($mv['purchased_units']) }} / خروج {{ $fmt($mv['consumed_units']) }}</div>
        </div>
    </div>

    @if($report['warehouse_distribution']->isNotEmpty())
        <div class="section-heading">توزیع موجودی دسته در انبارها</div>
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width: 30%;">نام انبار</th>
                    <th style="width: 14%;">تنوع کالا</th>
                    <th style="width: 16%;">موجودی فیزیکی</th>
                    <th style="width: 12%;">سهم تعدادی</th>
                    <th style="width: 14%;">بهای خرید (ریال)</th>
                    <th style="width: 14%;">ارزش روز (ریال)</th>
                </tr>
            </thead>
            <tbody>
                @foreach($report['warehouse_distribution'] as $wh)
                    <tr>
                        <td class="text-right bold">{{ $wh['warehouse']?->name ?? 'انبار' }}</td>
                        <td>{{ number_format($wh['items_count']) }} قلم</td>
                        <td class="bold">{{ $fmt($wh['total_units']) }}</td>
                        <td>{{ $wh['share_percent'] }}%</td>
                        <td>{{ number_format($wh['total_cost_value']) }}</td>
                        <td>{{ number_format($wh['total_market_value']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if($report['brand_breakdown']->isNotEmpty())
        <div class="section-heading">خلاصه تفکیک برندها در این دسته</div>
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width: 28%;">برند</th>
                    <th style="width: 14%;">تنوع کالا</th>
                    <th style="width: 16%;">موجودی فیزیکی</th>
                    <th style="width: 16%;">بهای خرید (ریال)</th>
                    <th style="width: 16%;">ارزش روز (ریال)</th>
                    <th style="width: 10%;">کسری بحرانی</th>
                </tr>
            </thead>
            <tbody>
                @foreach($report['brand_breakdown'] as $b)
                    <tr>
                        <td class="text-right bold">{{ $b['brand'] }}</td>
                        <td>{{ number_format($b['total_items_count']) }}</td>
                        <td class="bold">{{ $fmt($b['total_units_in_stock']) }}</td>
                        <td>{{ number_format($b['total_cost_value']) }}</td>
                        <td>{{ number_format($b['total_market_value']) }}</td>
                        <td>{{ $b['critical_stock_count'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="section-heading">فهرست کالاهای دسته «{{ $category->name }}»</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 4%;">#</th>
                <th style="width: 14%;">کد کالا (SKU)</th>
                <th style="width: 24%;">نام کالا</th>
                <th style="width: 12%;">برند / مشخصات</th>
                <th style="width: 10%;">موجودی</th>
                <th style="width: 12%;">نرخ روز (ریال)</th>
                <th style="width: 13%;">ارزش خرید (ریال)</th>
                <th style="width: 11%;">وضعیت</th>
            </tr>
        </thead>
        <tbody>
            @forelse($items as $idx => $item)
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td class="bold"><span class="ltr">{{ $item->code }}</span></td>
                    <td class="text-right bold">{{ $item->name }}</td>
                    <td>{{ $item->brand ?: '—' }} @if($item->model_spec) ({{ $item->model_spec }}) @endif</td>
                    <td class="bold">{{ $fmt($item->total_stock) }} {{ $item->unit }}</td>
                    <td>{{ $item->current_price ? number_format($item->current_price) : '—' }}</td>
                    <td class="bold">{{ number_format($item->total_cost_value) }}</td>
                    <td>
                        @if($item->is_below_min_stock)
                            <span class="text-rose bold">کسری بحرانی</span>
                        @elseif($item->is_below_reorder_point)
                            <span class="text-amber bold">نیاز به سفارش</span>
                        @else
                            <span class="text-emerald bold">مطلوب</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="8">هیچ کالایی در این دسته مطابق فیلترهای انتخابی یافت نشد.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="signatures-grid">
        <div class="sig-box">
            <div class="sig-title">مسئول انبار</div>
            <div>نام و امضا</div>
        </div>
        <div class="sig-box">
            <div class="sig-title">سرپرست بخش / خرید</div>
            <div>تأیید موجودی</div>
        </div>
        <div class="sig-box">
            <div class="sig-title">مدیریت مجموعه</div>
            <div>تأیید نهایی</div>
        </div>
    </div>
@endsection
