<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

class CatalogController extends Controller
{
    public function services(): View
    {
        return view('catalog.services');
    }

    public function parts(): View
    {
        return view('catalog.parts');
    }
}
