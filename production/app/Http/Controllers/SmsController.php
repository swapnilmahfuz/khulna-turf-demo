<?php

namespace App\Http\Controllers;

use App\Services\Sms\SmsOutbox;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SmsController extends Controller
{
    /** Owner: "Retry same SMS" for a failed message (O10). Same row, never a second successful send. */
    public function retry(Request $request, SmsOutbox $sms, int $id): RedirectResponse
    {
        $ok = $sms->retryFailed($request->user(), $id);
        $sms->attempt($id);

        return back()->with('status', $ok ? 'The SMS was queued again.' : 'That SMS is not in a failed state.');
    }
}
