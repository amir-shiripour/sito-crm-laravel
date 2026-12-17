<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $guard = 'web';

        $permission = Permission::firstOrCreate(
            ['name' => 'properties.bookings.reply', 'guard_name' => $guard],
            ['display_name' => 'پاسخ به پیام مهمان در رزروها']
        );

        foreach (['super-admin', 'admin', 'property_host'] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', $guard)->first();
            if ($role && !$role->hasPermissionTo($permission)) {
                $role->givePermissionTo($permission);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // تفکیک یادداشت‌های سیستمی قدیمی (پرداخت آنلاین/دستی و رد فیش) از ستون notes به meta.system_logs
        if (Schema::hasTable('property_rental_bookings')) {
            DB::table('property_rental_bookings')
                ->whereNotNull('notes')
                ->where('notes', '!=', '')
                ->orderBy('id')
                ->chunkById(100, function ($rows) {
                    foreach ($rows as $row) {
                        $notes = trim((string) $row->notes);
                        if ($notes === '') {
                            continue;
                        }

                        $meta = [];
                        if (!empty($row->meta)) {
                            $decoded = is_string($row->meta) ? json_decode($row->meta, true) : (array) $row->meta;
                            if (is_array($decoded)) {
                                $meta = $decoded;
                            }
                        }

                        $systemLogs = is_array($meta['system_logs'] ?? null) ? $meta['system_logs'] : [];
                        $extractedLogs = [];
                        $cleanNotes = $notes;

                        // ۱) استخراج بخش «رد فیش واریزی: ...» که با « | » الحاق شده بود
                        if (preg_match_all('/(?:\s*\|\s*)?(رد فیش واریزی:\s*[^|]+)/u', $cleanNotes, $matches)) {
                            foreach ($matches[1] as $matchedText) {
                                $extractedLogs[] = [
                                    'type' => 'receipt_rejected',
                                    'message' => trim($matchedText),
                                    'actor_name' => 'مدیریت سامانه',
                                    'created_at' => $row->updated_at ?: now()->toDateTimeString(),
                                ];
                            }
                            $cleanNotes = preg_replace('/(?:\s*\|\s*)?رد فیش واریزی:\s*[^|]+/u', '', $cleanNotes);
                            $cleanNotes = trim((string) $cleanNotes, " \t\n\r\0\x0B|");
                        }

                        // ۲) اگر کل یا بخش باقی‌مانده از notes متن سیستمی پرداخت آنلاین یا تأیید دستی است
                        $isOnlinePaymentNote = (bool) preg_match('/^پرداخت آنلاین موفق از طریق درگاه\s+.+\|\s*شماره پیگیری:/u', $cleanNotes);
                        $isManualAdminNote = ($cleanNotes === 'تأیید و ثبت پرداخت دستی توسط مدیر سامانه');

                        if ($isOnlinePaymentNote || $isManualAdminNote) {
                            $extractedLogs[] = [
                                'type' => 'payment',
                                'message' => $cleanNotes,
                                'actor_name' => $isOnlinePaymentNote ? 'درگاه پرداخت' : 'مدیر سامانه',
                                'created_at' => $row->confirmed_at ?: ($row->updated_at ?: now()->toDateTimeString()),
                            ];
                            $cleanNotes = '';
                        }

                        if (!empty($extractedLogs)) {
                            $existingMessages = array_column($systemLogs, 'message');
                            foreach ($extractedLogs as $log) {
                                if (!in_array($log['message'], $existingMessages, true)) {
                                    $systemLogs[] = $log;
                                }
                            }
                            $meta['system_logs'] = $systemLogs;

                            DB::table('property_rental_bookings')
                                ->where('id', $row->id)
                                ->update([
                                    'notes' => $cleanNotes !== '' ? $cleanNotes : null,
                                    'meta' => json_encode($meta, JSON_UNESCAPED_UNICODE),
                                ]);
                        }
                    }
                });
        }
    }

    public function down(): void
    {
        $permission = Permission::where('name', 'properties.bookings.reply')->where('guard_name', 'web')->first();
        if ($permission) {
            $permission->roles()->detach();
            $permission->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
