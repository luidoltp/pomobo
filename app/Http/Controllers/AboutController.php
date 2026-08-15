<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class AboutController extends Controller
{
    public function __invoke(): View
    {
        return view('about', [
            'version' => config('pomobo.version', 'development'),
            'repository' => 'https://github.com/luidoltp/pomobo',
        ]);
    }
}
