<?php
namespace App\Http\Controllers;
use App\Services\SchoolBrand;
use App\Services\SchoolContext;

final class SchoolBrandController extends Controller
{
    public function logo()
    {
        return SchoolBrand::response(SchoolContext::id());
    }
}
