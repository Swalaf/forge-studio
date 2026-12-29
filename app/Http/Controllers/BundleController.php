<?php

namespace App\Http\Controllers;

use App\Models\Bundle;
use Illuminate\View\View;

class BundleController extends Controller
{
    public function index(): View
    {
        return view('bundles.index', [
            'bundles' => Bundle::live()->with('products.banner')->latest()->get()->filter->isAvailable()->values(),
        ]);
    }

    public function show(Bundle $bundle): View
    {
        $bundle->load('products.banner', 'products.category');
        abort_unless($bundle->isAvailable(), 404);

        return view('bundles.show', ['bundle' => $bundle]);
    }
}
