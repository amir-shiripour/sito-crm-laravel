<?php

namespace Modules\FieldService\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\View\View;
use Modules\FieldService\App\Models\Category;

class CategoriesManagementController extends Controller
{
    public function index(): View
    {
        return view('fieldservice::admin.categories-index');
    }

    public function create(): View
    {
        return view('fieldservice::admin.categories-form', ['categoryId' => null]);
    }

    public function edit(Category $category): View
    {
        return view('fieldservice::admin.categories-form', ['categoryId' => $category->id]);
    }
}
