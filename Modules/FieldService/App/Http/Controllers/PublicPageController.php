<?php

namespace Modules\FieldService\App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Modules\FieldService\App\Models\FieldServiceSetting;

class PublicPageController extends Controller
{
    private const ALLOWED_PAGES = ['faq', 'about', 'rules', 'invite', 'feedback'];

    public function show(string $page): View
    {
        if (!in_array($page, self::ALLOWED_PAGES, true)) {
            abort(404);
        }

        $data = [
            'technicianPayoutShare'     => 85,
            'landingAnnouncement'       => FieldServiceSetting::get('landing_announcement_text', 'جذب و استخدام سراسری تکنسین و متخصصان فنی در مازندران'),
            'supportPhone'              => FieldServiceSetting::getSupportPhone(),
            'companyName'               => FieldServiceSetting::get('landing_company_name', 'شرکت زانیار آزادیار سهند'),
            'companyRegistrationNumber' => FieldServiceSetting::get('landing_company_registration_number', '7964'),
        ];

        return view("themes.fieldservice.pages.{$page}", $data);
    }

    public function submitFeedback(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name'    => 'required|string|max:120',
            'mobile'  => 'nullable|string|max:20',
            'type'    => 'required|in:suggestion,complaint',
            'message' => 'required|string|min:5|max:2000',
        ], [
            'name.required'    => 'لطفاً نام خود را وارد کنید.',
            'message.required' => 'لطفاً متن انتقاد یا پیشنهاد را بنویسید.',
            'message.min'      => 'متن پیام باید حداقل ۵ کاراکتر باشد.',
        ]);

        Log::info('FieldService public feedback received', [
            'type'    => $validated['type'],
            'name'    => $validated['name'],
            'mobile'  => $validated['mobile'] ?? null,
            'message' => $validated['message'],
            'user_id' => auth()->id(),
        ]);

        return back()->with('success', 'پیام شما با موفقیت ثبت شد. از انتقاد یا پیشنهاد شما سپاسگزاریم.');
    }
}
