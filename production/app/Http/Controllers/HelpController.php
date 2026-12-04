<?php

namespace App\Http\Controllers;

use App\Support\Faq;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Questions and answers for the people who run the turf. Everybody who is logged in; each one sees only the questions for what their role may do. */
class HelpController extends Controller
{
    public function index(Request $request): View
    {
        $items = Faq::for($request->user());
        $topics = [];
        foreach ($items as $i) {
            $topics[$i['topic']][] = $i;
        }

        return view('help.index', ['topics' => $topics, 'count' => count($items)]);
    }

    public function json(Request $request): JsonResponse
    {
        return response()->json(['items' => Faq::for($request->user())])->header('Cache-Control', 'private, no-cache');
    }
}
