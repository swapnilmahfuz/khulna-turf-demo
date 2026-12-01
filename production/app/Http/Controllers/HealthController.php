<?php

namespace App\Http\Controllers;

use App\Support\Preflight;
use Illuminate\View\View;

/** The Owner's "is everything working?" page. */
class HealthController extends Controller
{
    public function index(Preflight $preflight): View
    {
        return view('admin.health', ['checks' => $preflight->checks()]);
    }
}
