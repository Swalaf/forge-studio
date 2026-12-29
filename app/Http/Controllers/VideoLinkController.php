<?php

namespace App\Http\Controllers;

use App\Models\Video;
use Illuminate\Http\RedirectResponse;

class VideoLinkController extends Controller
{
    public function __invoke(Video $video): RedirectResponse
    {
        return redirect()->to($video->targetUrl())->header('X-Robots-Tag', 'noindex');
    }
}
