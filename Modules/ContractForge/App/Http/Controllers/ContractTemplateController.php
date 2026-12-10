<?php

namespace Modules\ContractForge\App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\ContractForge\App\Models\ContractTemplate;
use Modules\ContractForge\Services\ContractModuleHelper;

class ContractTemplateController extends Controller
{
    public function index()
    {
        $templates = ContractTemplate::orderBy('created_at', 'desc')->get();
        return view('contractforge::user.templates.index', compact('templates'));
    }

    public function create(Request $request)
    {
        $entityTypes = ContractModuleHelper::getAvailableEntityTypes();
        $defaultEntityType = old('entity_type', $request->query('entity_type', array_key_first($entityTypes) ?? 'treatment_plan'));
        $tokens = $this->getAvailableTokens($defaultEntityType);
        $tokensByEntityType = [];
        foreach (array_keys($entityTypes) as $et) {
            $tokensByEntityType[$et] = $this->getAvailableTokens($et);
        }

        $fieldServiceActive = ContractModuleHelper::isModuleActive('FieldService');
        $bookingActive = ContractModuleHelper::isModuleActive('Booking');
        $technicianPresetBlocks = $fieldServiceActive ? $this->getTechnicianPresetBlocks() : [];
        $technicianTermsPresetBlocks = $fieldServiceActive ? $this->getTechnicianTermsPresetBlocks() : [];

        $sourceTemplate = null;
        if ($request->filled('duplicate_id')) {
            $sourceTemplate = ContractTemplate::find($request->duplicate_id);
        }

        return view('contractforge::user.templates.create', compact(
            'entityTypes',
            'tokens',
            'tokensByEntityType',
            'sourceTemplate',
            'fieldServiceActive',
            'bookingActive',
            'technicianPresetBlocks',
            'technicianTermsPresetBlocks'
        ));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'entity_type' => 'required|string',
            'blocks' => 'nullable|array',
            'css_style' => 'nullable|string',
        ]);

        // Default block structure if none provided
        $blocks = $request->blocks ? array_values($request->blocks) : [
            ['type' => 'header', 'title' => 'قرارداد درمان'],
            ['type' => 'text', 'content' => "این قرارداد فی‌مابین طرفین منعقد گردید.\nنام بیمار: {patient_name}\nتاریخ: {today_jalali}"],
            ['type' => 'table', 'content' => 'plan_items_table'],
            ['type' => 'footer', 'content' => 'مهر و امضای پزشک / امضای بیمار']
        ];

        ContractTemplate::create([
            'name' => $request->name,
            'entity_type' => $request->entity_type,
            'blocks' => $blocks,
            'css_style' => $request->css_style,
            'created_by' => auth()->id() ?: 1,
            'is_active' => true,
        ]);

        return redirect()->route('user.contracts.templates.index')
            ->with('success', 'قالب قرارداد با موفقیت ایجاد شد.');
    }

    public function edit(ContractTemplate $template)
    {
        $entityTypes = ContractModuleHelper::getAvailableEntityTypes();
        $tokens = $this->getAvailableTokens($template->entity_type);
        $tokensByEntityType = [];
        foreach (array_keys($entityTypes) as $et) {
            $tokensByEntityType[$et] = $this->getAvailableTokens($et);
        }

        $fieldServiceActive = ContractModuleHelper::isModuleActive('FieldService');
        $bookingActive = ContractModuleHelper::isModuleActive('Booking');
        $technicianPresetBlocks = $fieldServiceActive ? $this->getTechnicianPresetBlocks() : [];
        $technicianTermsPresetBlocks = $fieldServiceActive ? $this->getTechnicianTermsPresetBlocks() : [];

        return view('contractforge::user.templates.edit', compact(
            'template',
            'entityTypes',
            'tokens',
            'tokensByEntityType',
            'fieldServiceActive',
            'bookingActive',
            'technicianPresetBlocks',
            'technicianTermsPresetBlocks'
        ));
    }

    public function update(Request $request, ContractTemplate $template)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'entity_type' => 'required|string',
            'blocks' => 'nullable|array',
            'css_style' => 'nullable|string',
        ]);

        $template->update([
            'name' => $request->name,
            'entity_type' => $request->entity_type,
            'blocks' => $request->blocks ? array_values($request->blocks) : [],
            'css_style' => $request->css_style,
        ]);

        return redirect()->route('user.contracts.templates.index')
            ->with('success', 'قالب قرارداد با موفقیت ویرایش شد.');
    }

    public function destroy(ContractTemplate $template)
    {
        $template->delete();
        return redirect()->route('user.contracts.templates.index')
            ->with('success', 'قالب قرارداد با موفقیت حذف شد.');
    }

    protected function getAvailableTokens(string $entityType): array
    {
        if ($entityType === 'treatment_plan') {
            return [
                'contract_number' => 'شماره یکتای قرارداد',
                'patient_name' => 'نام بیمار',
                'patient_phone' => 'شماره تماس بیمار',
                'patient_national_code' => 'کد ملی بیمار',
                'patient_case_number' => 'شماره پرونده بیمار',
                'patient_email' => 'ایمیل بیمار',
                'plan_id' => 'شناسه طرح درمان',
                'plan_status' => 'وضعیت طرح درمان',
                'plan_date' => 'تاریخ طرح درمان (جلالی)',
                'today_jalali' => 'تاریخ امروز (جلالی)',
                'system_currency' => 'واحد پول سیستم (تومان/ریال)',
                'clinic_name' => 'نام کلینیک / مجموعه',
                'clinic_phone' => 'شماره تماس کلینیک',
                'clinic_address' => 'آدرس کلینیک',
                
                // Monetary amounts in numbers
                'plan_total' => 'مبلغ کل طرح درمان (عدد)',
                'plan_final_payable' => 'مبلغ نهایی قابل پرداخت (عدد)',
                'plan_discount' => 'مبلغ تخفیف (عدد)',
                'plan_tax' => 'مبلغ مالیات (عدد)',
                
                // Monetary amounts in words
                'plan_total_in_words' => 'مبلغ کل به حروف (مثال: سیصد میلیون تومان)',
                'plan_final_payable_in_words' => 'مبلغ نهایی قابل پرداخت به حروف',
                'plan_discount_in_words' => 'مبلغ تخفیف به حروف',
                'plan_tax_in_words' => 'مبلغ مالیات به حروف',
                'plan_notes' => 'یادداشت‌های طرح درمان',
                
                // Installment tokens
                'installment_option_title' => 'عنوان روش پرداخت اقساطی',
                'installment_down_payment' => 'مبلغ پیش‌پرداخت (عدد)',
                'installment_down_payment_in_words' => 'مبلغ پیش‌پرداخت به حروف',
                'installment_down_payment_percent' => 'درصد پیش‌پرداخت (فقط عدد، مثال: 20)',
                'installment_down_payment_percent_label' => 'درصد پیش‌پرداخت با پسوند (مثال: ۲۰ درصد)',
                'installment_fee_value' => 'مبلغ سود / کارمزد اقساط (عدد)',
                'installment_fee_value_in_words' => 'مبلغ سود / کارمزد اقساط به حروف',
                'installment_fee_percent' => 'درصد سود / کارمزد اقساط (فقط عدد، مثال: 4)',
                'installment_fee_percent_label' => 'درصد سود / کارمزد اقساط با پسوند (مثال: ۴ درصد)',
                'installment_profit_amount' => 'مبلغ سود اقساط (مترادف fee_value)',
                'installment_profit_in_words' => 'مبلغ سود اقساط به حروف',
                'installment_profit_percent' => 'درصد سود اقساط (فقط عدد)',
                'installment_profit_percent_label' => 'درصد سود اقساط با پسوند (مثال: ۴ درصد)',
                'installment_monthly_amount' => 'مبلغ هر قسط ماهیانه (عدد)',
                'installment_monthly_amount_in_words' => 'مبلغ هر قسط به حروف',
                'installment_remaining_amount' => 'مبلغ باقیمانده اقساط (عدد)',
                'installment_remaining_amount_in_words' => 'مبلغ باقیمانده اقساط به حروف',
                'installment_months' => 'تعداد ماه‌های اقساط',
                'installment_due_day' => 'روز سررسید اقساط',
                'installment_start_date' => 'تاریخ شروع اقساط',
                'total_cheques' => 'تعداد چک‌های دریافتی',
                'total_installment_stages' => 'تعداد مراحل پرداخت',
                
                // Tables
                'plan_items_table' => 'جدول خدمات و ایمپلنت‌ها (HTML)',
                'cheques_table' => 'جدول چک‌های دریافتی (HTML)',
                'installment_breakdown_table' => 'جدول اقساط و مراحل پرداخت (HTML)',
            ];
        }
        if ($entityType === 'field_service_technician') {
            $tokens = [
                'contract_number'         => 'شماره یکتای قرارداد',
                'technician_id'           => 'شناسه تکنسین',
                'technician_name'         => 'نام و نام خانوادگی تکنسین',
                'technician_first_name'   => 'نام تکنسین',
                'technician_last_name'    => 'نام خانوادگی تکنسین',
                'technician_mobile'       => 'شماره موبایل تکنسین',
                'technician_radius_km'    => 'شعاع فعالیت (کیلومتر)',
                'technician_tier'         => 'سطح تکنسین',
                'technician_status'       => 'وضعیت تکنسین',
                'technician_verified_at'  => 'تاریخ تایید احراز هویت',
                'technician_skills_list'  => 'لیست متنی تخصص‌ها و خدمات',
                'technician_skills_table' => 'جدول تخصص‌ها و خدمات (HTML)',
                'platform_name'           => 'نام پلتفرم / مجموعه',
                'today_jalali'            => 'تاریخ امروز (جلالی)',
            ];

            if (class_exists(\App\Models\CustomUserField::class)) {
                $customFields = \App\Models\CustomUserField::where('role_name', 'technician')->orderBy('id')->get();
                $reservedKeys = array_keys($tokens);

                foreach ($customFields as $field) {
                    $key = in_array($field->field_name, $reservedKeys, true)
                        ? 'cf_' . $field->field_name
                        : $field->field_name;
                    $tokens[$key] = ($field->label ?: $field->field_name) . ' (فیلد سفارشی)';
                }
            }

            return $tokens;
        }

        return [];
    }

    protected function getTechnicianPresetBlocks(): array
    {
        return [
            [
                'type' => 'header',
                'align' => 'center',
                'show_border' => '1',
                'title' => 'قرارداد همکاری تکنسین با اپلیکیشن اجی مجی',
                'subtitle' => 'شرکت زانیار آزادیار سهند (شماره ثبت ۷۹۶۴)',
            ],
            [
                'type' => 'heading',
                'level' => 'h2',
                'align' => 'right',
                'show_border' => '1',
                'title' => 'ماده ۱: طرف‌های قرارداد',
            ],
            [
                'type' => 'text',
                'align' => 'justify',
                'content' => "• شرکت: شرکت زانیار آزادیار سهند، شماره ثبت ۷۹۶۴، شناسه ملی {company_national_id}، نشانی {company_address}\n• تکنسین: {technician_name}، کد ملی {national_code}، شماره تماس {technician_mobile}، نشانی {address}\n• کد اختصاصی تکنسین: {technician_id}",
            ],
            [
                'type' => 'heading',
                'level' => 'h2',
                'align' => 'right',
                'show_border' => '1',
                'title' => 'ماده ۲: موضوع قرارداد',
            ],
            [
                'type' => 'text',
                'align' => 'justify',
                'content' => 'تکنسین به‌عنوان همکار مستقل، خدمات رسته کاری خود را از طریق وب‌اپلیکیشن اجی مجی ارائه می‌دهد. رسته‌های کاری تکنسین عبارت‌اند از: {technician_skills_list}.',
            ],
            [
                'type' => 'heading',
                'level' => 'h2',
                'align' => 'right',
                'show_border' => '1',
                'title' => 'ماده ۳: ماهیت همکاری',
            ],
            [
                'type' => 'text',
                'align' => 'justify',
                'content' => "• تکنسین پیمانکار مستقل است و رابطه استخدامی با شرکت ندارد.\n• تکنسین مسئول انجام کار و کیفیت آن است.\n• شرکت صرفاً واسط ارتباط با مشتری، ثبت سفارش و تسویه مالی است.",
            ],
            [
                'type' => 'heading',
                'level' => 'h2',
                'align' => 'right',
                'show_border' => '1',
                'title' => 'ماده ۴: دریافت آدرس و اطلاعات مشتری',
            ],
            [
                'type' => 'text',
                'align' => 'justify',
                'content' => "• آدرس‌ها و موقعیت‌هایی که اپلیکیشن بر اساس لوکیشن به تکنسین نشان می‌دهد، در سیستم ثبت می‌شوند.\n• تکنسین متعهد می‌شود این اطلاعات را فقط برای انجام کار مشتری استفاده کند و آن را در جای دیگری ذخیره، کپی یا منتشر نکند.\n• انجام کار مشتری اپلیکیشن خارج از اپلیکیشن ممنوع است.",
            ],
            [
                'type' => 'heading',
                'level' => 'h2',
                'align' => 'right',
                'show_border' => '1',
                'title' => 'ماده ۵: مسئولیت و حوادث',
            ],
            [
                'type' => 'text',
                'align' => 'justify',
                'content' => "• در صورت بروز هر گونه حادثه، خسارت یا آسیب ناشی از کار تکنسین یا در جریان انجام کار، مسئولیت عمل بر عهده تکنسین است.\n• حادثه‌ای که خارج از کنترل تکنسین باشد، مطابق قوانین جاری بررسی می‌شود.\n• شرکت در قبال حوادثی که در محل مشتری و در جریان کار تکنسین رخ می‌دهد، مسئولیت مستقیم ندارد، مگر در مواردی که قانون صراحتاً تعیین کند.",
            ],
            [
                'type' => 'heading',
                'level' => 'h2',
                'align' => 'right',
                'show_border' => '1',
                'title' => 'ماده ۶: کارمزد و پرداخت',
            ],
            [
                'type' => 'text',
                'align' => 'justify',
                'content' => "• کارمزد شرکت ۱۰ درصد از مبلغ هر فاکتور است.\n• پرداخت به تکنسین طبق زمان‌بندی اعلام‌شده در پنل انجام می‌شود.\n• کسر کارمزد و هزینه‌های دیگر قبل از اعلام دقیق، با رضایت تکنسین اعمال نمی‌شود.",
            ],
            [
                'type' => 'heading',
                'level' => 'h2',
                'align' => 'right',
                'show_border' => '1',
                'title' => 'ماده ۷: رفتار و تعهدات',
            ],
            [
                'type' => 'text',
                'align' => 'justify',
                'content' => "• تکنسین متعهد است در مدت تعیین‌شده کار را انجام دهد یا در صورت نتوانستن، از طریق اپ گزارش دهد.\n• تکنسین نباید مشتری را بیرون از اپ به خود جذب کند.\n• تکنسین متعهد به رعایت قوانین ایمنی و مجوزهای تخصصی است.",
            ],
            [
                'type' => 'heading',
                'level' => 'h2',
                'align' => 'right',
                'show_border' => '1',
                'title' => 'ماده ۸: مدارک و صلاحیت',
            ],
            [
                'type' => 'text',
                'align' => 'justify',
                'content' => 'تکنسین تأیید می‌کند که مدارک ارائه‌شده صحیح است و در صورت نیاز به پروانه، مجوز معتبر دارد. اطلاع از ابطال یا انقضای مجوز باید فوراً داده شود.',
            ],
            [
                'type' => 'heading',
                'level' => 'h2',
                'align' => 'right',
                'show_border' => '1',
                'title' => 'ماده ۹: حریم خصوصی و ویدیو',
            ],
            [
                'type' => 'text',
                'align' => 'justify',
                'content' => "• ضبط و استفاده از ویدیوی کار طبق رضایت کتبی جداگانه انجام می‌شود.\n• تکنسین اطلاعات شخصی مشتری را منتشر نمی‌کند.",
            ],
            [
                'type' => 'heading',
                'level' => 'h2',
                'align' => 'right',
                'show_border' => '1',
                'title' => 'ماده ۱۰: فسخ و تعلیق',
            ],
            [
                'type' => 'text',
                'align' => 'justify',
                'content' => "• در صورت تخلف از مواد ۴ و ۷، شرکت می‌تواند حساب تکنسین را تعلیق یا قرارداد را فسخ کند.\n• هرگونه تعلیق با اطلاع کتبی و امکان دفاع انجام می‌شود.",
            ],
            [
                'type' => 'heading',
                'level' => 'h2',
                'align' => 'right',
                'show_border' => '1',
                'title' => 'ماده ۱۱: حل اختلاف',
            ],
            [
                'type' => 'text',
                'align' => 'justify',
                'content' => 'اختلافات ابتدا از طریق مذاکره و سپس در مراجع صالح قانونی بررسی می‌شود.',
            ],
            [
                'type' => 'heading',
                'level' => 'h2',
                'align' => 'right',
                'show_border' => '1',
                'title' => 'ماده ۱۲: مدت و امضا',
            ],
            [
                'type' => 'text',
                'align' => 'justify',
                'content' => 'این قرارداد از تاریخ امضا به مدت {contract_duration} معتبر است و با امضای طرفین لازم‌الاجرا می‌شود.',
            ],
            [
                'type' => 'footer',
                'align' => 'center',
                'content' => 'امضای شرکت: .................        امضای تکنسین: .................',
            ],
        ];
    }

    protected function getTechnicianTermsPresetBlocks(): array
    {
        return [
            [
                'type' => 'header',
                'align' => 'center',
                'show_border' => '1',
                'title' => 'قوانین و مقررات سایت {platform_name}: سلب مسئولیت کامل',
                'subtitle' => 'توافقنامه لازم‌الاجرای عضویت و استفاده از پلتفرم {platform_name}',
            ],
            [
                'type' => 'heading',
                'level' => 'h2',
                'align' => 'right',
                'show_border' => '1',
                'title' => 'مقدمه',
            ],
            [
                'type' => 'text',
                'align' => 'justify',
                'content' => "با کلیک بر روی گزینه «پذیرش قوانین و مقررات» و عضویت در پلتفرم {platform_name}، شما به صورت قطعی و غیرقابل برگشت، موافقت خود را با سلب کامل هرگونه مسئولیت از سایت {platform_name} در قبال تمامی فعالیت‌ها و تعاملات صورت گرفته در این پلتفرم اعلام می‌دارید. این سند به منزله یک توافقنامه لازم‌الاجرا تلقی می‌شود و شما نمی‌توانید بعداً ادعا کنید که از محتوای آن بی‌اطلاع بوده‌اید. استفاده مستمر شما از این سایت به معنی پذیرش بی‌قید و شرط تمامی تغییرات آتی در قوانین است.",
            ],
            [
                'type' => 'heading',
                'level' => 'h2',
                'align' => 'right',
                'show_border' => '1',
                'title' => 'بخش اول: ماهیت پلتفرم و سلب مسئولیت کامل',
            ],
            [
                'type' => 'text',
                'align' => 'justify',
                'content' => "• نقش {platform_name}: {platform_name} صرفاً یک فضای مجازی برای معرفی تکنسین‌ها، فروشگاه‌ها و شرکت‌های گارانتی به مشتریان است. این پلتفرم هیچ‌گونه ارتباط استخدامی، قراردادی، یا قانونی با هیچ‌یک از کاربران (اعم از تکنسین، فروشنده یا شرکت گارانتی) ندارد.\n\n• سلب مسئولیت مطلق: کاربران صراحتاً می‌پذیرند که {platform_name} هیچ‌گونه مسئولیت حقوقی یا قضایی در قبال موارد زیر ندارد و تمامی مسئولیت‌ها مستقیماً بر عهده طرفین معامله (مشتری، تکنسین، فروشگاه یا شرکت گارانتی) است:\n  - کیفیت خدمات یا کالا: شامل نصب، تعمیر، عملکرد، یا اصالت کالا.\n  - خسارات: هرگونه آسیب، صدمه، یا خسارت مالی و جانی ناشی از نصب، تعمیر یا هرگونه فعالیت تکنسین.\n  - مسائل مالی: هرگونه اختلاف در زمینه پرداخت دستمزد، هزینه لوازم مصرفی یا فاکتورهای صادر شده.\n  - اطلاعات کاربران: صحت و سقم اطلاعات هویتی و فنی ارائه‌شده توسط تکنسین‌ها، فروشگاه‌ها و شرکت‌های گارانتی.\n\n• توافق مستقیم: هرگونه توافق (کتبی یا شفاهی)، قرارداد، یا معامله‌ای که بین طرفین انجام می‌شود، کاملاً مستقل از {platform_name} است و پلتفرم در این فرآیند نه واسطه است و نه تضمین‌کننده.\n\n• عدم وجود رابطه کارگزاری: کاربران (اعم از تکنسین، فروشنده یا شرکت گارانتی) صراحتاً تأیید می‌نمایند که رابطه آن‌ها با پلتفرم {platform_name} صرفاً یک رابطه کاربری مستقل است و هیچ‌گونه رابطه استخدامی، کارگزاری، نمایندگی، یا شراکت میان آن‌ها و {platform_name} وجود ندارد. هر فرد مسئول مالیات و بیمه خود است و پلتفرم هیچ‌گونه تعهدی در قبال آن‌ها ندارد.",
            ],
            [
                'type' => 'heading',
                'level' => 'h2',
                'align' => 'right',
                'show_border' => '1',
                'title' => 'بخش دوم: تعهدات و الزامات کاربران',
            ],
            [
                'type' => 'text',
                'align' => 'justify',
                'content' => "• مسئولیت اصالت و کیفیت کالا: مشتری متعهد می‌شود پیش از درخواست خدمات نصب یا تعمیر، اصالت، سلامت و مطابقت کالای دریافتی با فاکتور خرید خود را از هر نظر (شامل مدل، ظرفیت، برند و نو بودن) به دقت بررسی و تأیید کند. با پذیرش خدمات و اعزام نصاب، مشتری حق هرگونه اعتراض در خصوص عدم تطابق کالا با فاکتور، تقلب، یا هرگونه عیب و ایراد ظاهری را از خود سلب می‌نماید. نصاب تنها مسئولیت اجرای خدمات فنی را بر عهده دارد و هیچ‌گونه تعهد و وظیفه‌ای برای بررسی یا تأیید اصالت و مطابقت کالا ندارد.\n\n• تعهد به قوانین کشور: تمامی کاربران (اعم از حقیقی و حقوقی) متعهد به رعایت کامل قوانین جمهوری اسلامی ایران، از جمله قانون تجارت الکترونیک و جرائم رایانه‌ای هستند.\n\n• مسئولیت محتوا و حق ویرایش: مسئولیت کامل محتوای منتشرشده در سایت، بر عهده منتشرکننده آن است. سایت {platform_name} حق دارد هرگونه محتوای ارسالی توسط کاربران را که با قوانین سایت، اخلاق عمومی یا قوانین کشور مغایرت دارد، بدون اطلاع قبلی و بدون نیاز به کسب اجازه، حذف یا ویرایش نماید.\n\n• پرداخت و وجه‌التزام: مشتری صراحتاً می‌پذیرد که در صورت عدم پرداخت مطالبات تکنسین، تکنسین حق دارد این موضوع را از طریق مراجع قضایی پیگیری کند. مشتری همچنین با پرداخت وجه‌التزام روزانه معادل یک درصد از مبلغ فاکتور تا زمان تسویه کامل موافقت می‌نماید. این مبلغ کاملاً قانونی بوده و به فاکتور اصلی اضافه خواهد شد.\n\n• ضمانت جبران خسارت: هر کاربری که به دلیل فعالیت‌های خود موجب طرح دعوای حقوقی یا کیفری علیه {platform_name} شود، متعهد به پرداخت تمامی خسارات و هزینه‌های دادرسی (شامل هزینه وکالت و جرائم احتمالی) به سایت است.\n\n• محدودیت سنی: استفاده از خدمات سایت {platform_name} تنها برای افرادی که اهلیت قانونی (بالای ۱۸ سال تمام) دارند، مجاز است. در صورت ثبت‌نام افراد فاقد اهلیت قانونی، مسئولیت هرگونه اقدام و خسارت ناشی از آن، بر عهده سرپرست یا ولی قهری آن‌ها خواهد بود.",
            ],
            [
                'type' => 'heading',
                'level' => 'h2',
                'align' => 'right',
                'show_border' => '1',
                'title' => 'بخش سوم: حق سلب و اسقاط حق اعتراض',
            ],
            [
                'type' => 'text',
                'align' => 'justify',
                'content' => "• اختیار مطلق سایت: در صورت نقض هر یک از قوانین توسط کاربر، {platform_name} مجاز است بدون اخطار قبلی و به صورت یک‌طرفه، حساب کاربری او را مسدود یا حذف نماید.\n\n• سلب حق اعتراض: کاربر با پذیرش این قوانین، صراحتاً حق هرگونه اعتراض، شکایت یا ادعای حقوقی/قضایی را نسبت به اقدامات سایت {platform_name} از خود سلب و ساقط می‌نماید. در چنین شرایطی، هرگونه موجودی در حساب کاربری متخلف نیز به صلاحدید سایت مسدود شده و غیرقابل پیگیری خواهد بود.",
            ],
            [
                'type' => 'heading',
                'level' => 'h2',
                'align' => 'right',
                'show_border' => '1',
                'title' => 'بخش چهارم: حریم خصوصی، امنیت و مرجع حل اختلافات',
            ],
            [
                'type' => 'text',
                'align' => 'justify',
                'content' => "• جمع‌آوری اطلاعات و سلب مسئولیت از افشای غیرعمدی: کاربران با عضویت، صراحتاً رضایت خود را برای جمع‌آوری و ذخیره‌سازی اطلاعات شخصی و کاربری خود اعلام می‌دارند. در صورتی که به دلیل حملات سایبری یا هر عامل غیرقابل پیش‌بینی، اطلاعات کاربران به صورت غیرعمدی افشا شود، {platform_name} هیچ‌گونه مسئولیت حقوقی یا قضایی در این خصوص نخواهد داشت.\n\n• حل اختلاف بین کاربران و تعیین داور: هرگونه اختلاف میان کاربران (مشتری، تکنسین، فروشگاه یا شرکت گارانتی) باید در وهله اول توسط خود آن‌ها حل و فصل شود. در صورت عدم توافق یا عدم حصول سازش، طرفین صراحتاً می‌پذیرند که آقای امین حاجیان فرزند یوسف به عنوان داور مرضی‌الطرفین، به حل و فصل اختلافات بپردازد. رای داور برای طرفین قطعی، لازم‌الاتباع و غیرقابل اعتراض است و حق هرگونه اعتراض به رای یا درخواست ابطال آن از طریق مراجع قضایی، از طرفین سلب و ساقط می‌گردد. شرط داوری، مستقل از قرارداد اصلی می‌باشد. شیوه ابلاغ رای داور در اختیار و به صلاحیت ایشان است و هزینه داوری ۱۰ درصد از اصل خواسته طرفین تعیین می‌گردد. شهر محل انجام داوری قائم‌شهر و مهلت داوری یک سال است. سایت {platform_name} در این فرآیند هیچ‌گونه دخالت، مسئولیت یا تعهدی ندارد.\n\n• مرجع قضایی و تفسیر قوانین: تنها مرجع صالح برای رسیدگی به اختلافات بین کاربر و {platform_name}، مراجع قضایی شهرستان قائم‌شهر است. طرفین با پذیرش این قوانین، حق طرح دعوا در سایر حوزه‌های قضایی را از خود سلب می‌نمایند. همچنین، تفسیر و اعمال تمامی قوانین و مقررات این سند، بر عهده مدیریت سایت {platform_name} است و کاربران با پذیرش این قوانین، حق هرگونه اعتراض به تفسیرهای انجام شده را از خود سلب می‌نمایند.\n\n• عدم تضمین پایداری خدمات: {platform_name} هیچ‌گونه تضمینی در خصوص پایداری، دسترسی دائمی و بدون وقفه به خدمات سایت ارائه نمی‌دهد. بروز هرگونه اختلال فنی، قطعی، یا نقص سیستمی خارج از کنترل پلتفرم است و کاربران حق هیچ‌گونه اعتراض یا مطالبه خسارت در این موارد را ندارند.",
            ],
            [
                'type' => 'heading',
                'level' => 'h2',
                'align' => 'right',
                'show_border' => '1',
                'title' => 'بخش پنجم: مقررات عمومی',
            ],
            [
                'type' => 'text',
                'align' => 'justify',
                'content' => "حقوق مالکیت معنوی: تمامی محتوا، از جمله متون، تصاویر، لوگوها، طرح‌های گرافیکی و علائم تجاری موجود در سایت، متعلق به {platform_name} است و هرگونه استفاده، کپی‌برداری یا انتشار آن‌ها بدون کسب اجازه کتبی، ممنوع و غیرقانونی است.\n\nقوه قهریه (Force Majeure): در صورت وقوع هرگونه حادثه غیرقابل پیش‌بینی و خارج از کنترل، شامل بلایای طبیعی، جنگ، شورش، قطعی سراسری اینترنت، تحریم یا اقدامات حکومتی، {platform_name} هیچ‌گونه مسئولیتی در قبال عدم انجام تعهدات خود نخواهد داشت.\n\nتفکیک‌پذیری (Severability): در صورتی که هر یک از بندها یا مفاد این قرارداد توسط مراجع ذی‌صلاح قانونی، نامعتبر یا غیرقابل اجرا تشخیص داده شود، این امر هیچ‌گونه خللی در اعتبار و اجرای سایر بندهای قرارداد ایجاد نخواهد کرد و سایر بندها همچنان معتبر و لازم‌الاجرا خواهند بود.",
            ],
        ];
    }
}
