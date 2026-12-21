<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class ContactController extends Controller
{
    public function send(Request $request)
    {
        $validated = $request->validate([
            'name'    => 'required|string|max:100',
            'email'   => 'required|email|max:150',
            'subject' => 'required|string|max:200',
            'message' => 'required|string|max:5000',
        ]);

        $to = config('mail.contact_address', config('mail.from.address', 'admin@sporttv.pro'));

        Mail::raw(
            "From: {$validated['name']} <{$validated['email']}>\n\n{$validated['message']}",
            function ($m) use ($validated, $to) {
                $m->to($to)
                  ->replyTo($validated['email'], $validated['name'])
                  ->subject("[SPORTTV.PRO] {$validated['subject']}");
            }
        );

        return redirect()
            ->route('contact', ['locale' => app()->getLocale()])
            ->with('contact_success', true);
    }
}
