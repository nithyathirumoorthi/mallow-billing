<?php

namespace App\Http\Controllers;

use App\Models\Merchant;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(): View
    {
        return view('home', [
            'merchants' => Merchant::query()->orderBy('name')->get(),
        ]);
    }
}
