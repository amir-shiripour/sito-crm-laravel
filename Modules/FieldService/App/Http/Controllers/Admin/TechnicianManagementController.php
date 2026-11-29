<?php

namespace Modules\FieldService\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\View\View;
use Modules\FieldService\App\Models\Technician;

class TechnicianManagementController extends Controller
{
    public function index(): View
    {
        return view('fieldservice::admin.technicians-index');
    }

    public function create(): View
    {
        return view('fieldservice::admin.technicians-form', ['technicianId' => null]);
    }

    public function edit(Technician $technician): View
    {
        return view('fieldservice::admin.technicians-form', ['technicianId' => $technician->id]);
    }
}
