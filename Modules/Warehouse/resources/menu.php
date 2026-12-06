<?php

use Modules\Warehouse\Entities\WarehouseSetting;

return [
    [
        'title'      => 'داشبورد انبار',
        'route'      => 'admin.warehouse.dashboard',
        'icon'       => '<svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" /></svg>',
        'group'      => 'warehouse',
        'position'   => 25.0,
        'permission' => 'warehouse.view',
    ],
    [
        'title'      => 'انبار موجودی',
        'route'      => 'admin.warehouse.inventory.index',
        'icon'       => '<svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" /></svg>',
        'group'      => 'warehouse',
        'position'   => 25.1,
        'permission' => 'warehouse.inventory.view',
        'show'       => function () {
            return class_exists(WarehouseSetting::class) && WarehouseSetting::isInventoryEnabled();
        },
    ],
    [
        'title'      => 'موجودی لحظه‌ای انبارها',
        'route'      => 'admin.warehouse.stock-levels.index',
        'icon'       => '<svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>',
        'group'      => 'warehouse',
        'position'   => 25.12,
        'permission' => 'warehouse.inventory.view',
        'show'       => function () {
            return class_exists(WarehouseSetting::class) && WarehouseSetting::isInventoryEnabled();
        },
    ],
    [
        'title'      => 'هشدار نقطه سفارش',
        'route'      => 'admin.warehouse.reorder-alerts.index',
        'icon'       => '<svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" /></svg>',
        'group'      => 'warehouse',
        'position'   => 25.13,
        'permission' => 'warehouse.inventory.view',
        'show'       => function () {
            return class_exists(WarehouseSetting::class) && WarehouseSetting::isInventoryEnabled();
        },
    ],
    [
        'title'      => 'شناسنامه کالاها',
        'route'      => 'admin.warehouse.items.index',
        'icon'       => '<svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" /></svg>',
        'group'      => 'warehouse',
        'position'   => 25.15,
        'permission' => 'warehouse.inventory.view',
        'show'       => function () {
            return class_exists(WarehouseSetting::class) && WarehouseSetting::isInventoryEnabled();
        },
    ],
    [
        'title'      => 'موجودی اول دوره',
        'route'      => 'admin.warehouse.opening-stocks.index',
        'icon'       => '<svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4m0 5c0 2.21-3.582 4-8 4s-8-1.79-8-4" /></svg>',
        'group'      => 'warehouse',
        'position'   => 25.155,
        'permission' => 'warehouse.inventory.view',
        'show'       => function () {
            return class_exists(WarehouseSetting::class) && WarehouseSetting::isInventoryEnabled();
        },
    ],
    [
        'title'      => 'رسید خرید کالا',
        'route'      => 'admin.warehouse.purchases.index',
        'icon'       => '<svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>',
        'group'      => 'warehouse',
        'position'   => 25.17,
        'permission' => 'warehouse.inventory.view',
        'show'       => function () {
            return class_exists(WarehouseSetting::class) && WarehouseSetting::isInventoryEnabled();
        },
    ],
    [
        'title'      => 'درخواست و انتقال کالا',
        'route'      => 'admin.warehouse.transfers.index',
        'icon'       => '<svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" /></svg>',
        'group'      => 'warehouse',
        'position'   => 25.18,
        'permission' => 'warehouse.inventory.view',
        'show'       => function () {
            return class_exists(WarehouseSetting::class) && WarehouseSetting::isInventoryEnabled();
        },
    ],
    [
        'title'      => 'خروج و مصرف کالا',
        'route'      => 'admin.warehouse.consumptions.index',
        'icon'       => '<svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" /></svg>',
        'group'      => 'warehouse',
        'position'   => 25.19,
        'permission' => 'warehouse.inventory.view',
        'show'       => function () {
            return class_exists(WarehouseSetting::class) && WarehouseSetting::isInventoryEnabled();
        },
    ],
    [
        'title'      => 'دسته‌بندی اقلام',
        'route'      => 'admin.warehouse.categories.index',
        'icon'       => '<svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16" /></svg>',
        'group'      => 'warehouse',
        'position'   => 25.16,
        'permission' => 'warehouse.inventory.view',
        'show'       => function () {
            return class_exists(WarehouseSetting::class) && WarehouseSetting::isInventoryEnabled();
        },
    ],
    [
        'title'      => 'مدیریت اموال',
        'route'      => 'admin.warehouse.assets.index',
        'icon'       => '<svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>',
        'group'      => 'warehouse',
        'position'   => 25.2,
        'permission' => 'warehouse.assets.view',
        'show'       => function () {
            return class_exists(WarehouseSetting::class) && WarehouseSetting::isAssetsEnabled();
        },
    ],
    [
        'title'      => 'تنظیمات انبار',
        'route'      => 'admin.warehouse.settings.edit',
        'icon'       => '<svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37c1 .608 2.296.07 2.572-1.065z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>',
        'group'      => 'warehouse-settings',
        'position'   => 25.9,
        'permission' => 'warehouse.settings.manage',
    ],
];
