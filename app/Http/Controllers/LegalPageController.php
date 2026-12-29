<?php

namespace App\Http\Controllers;

use App\Models\LegalPage;
use Illuminate\View\View;

class LegalPageController extends Controller
{
    public function __invoke(string $slug): View
    {
        return view('legal', ['page' => LegalPage::where('slug', $slug)->whereNotNull('published_at')->firstOrFail()]);
    }
}
