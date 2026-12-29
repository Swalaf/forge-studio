<?php

namespace App\Http\Controllers;

use App\Support\FreeTools;
use Illuminate\View\View;

class ToolController extends Controller
{
    public function index(): View
    {
        return view('tools.index', ['tools' => FreeTools::ALL]);
    }

    public function show(string $tool): View
    {
        abort_unless(isset(FreeTools::ALL[$tool]), 404);

        return view('tools.show', [
            'slug' => $tool,
            'tool' => FreeTools::ALL[$tool],
            'product' => FreeTools::product($tool),
        ]);
    }
}
