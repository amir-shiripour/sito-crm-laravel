<?php

namespace Modules\FieldService\App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\View\View;
use Modules\FieldService\App\Models\FieldServiceSetting;

class PublicPageController extends Controller
{
    private const ALLOWED_PAGES = ['calculator', 'steps', 'faq', 'about'];

    public function show(string $page): View
    {
        if (!in_array($page, self::ALLOWED_PAGES, true)) {
            abort(404);
        }

        $data = [
            'technicianPayoutShare'     => 85,
            'landingAnnouncement'       => FieldServiceSetting::get('landing_announcement_text', 'جذب و استخدام سراسری تکنسین و متخصصان فنی در مازندران'),
            'supportPhone'              => FieldServiceSetting::get('landing_support_phone', '011-32152520'),
            'companyName'               => FieldServiceSetting::get('landing_company_name', 'شرکت زانیار آزادیار سهند'),
            'companyRegistrationNumber' => FieldServiceSetting::get('landing_company_registration_number', ''),
        ];

        return view("themes.fieldservice.pages.{$page}", $data);
    }
}
