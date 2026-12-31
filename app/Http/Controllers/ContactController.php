<?php

namespace App\Http\Controllers;

use App\Mail\ContactMessage;
use App\Rules\ValidPhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class ContactController extends Controller
{
    private const SUBJECTS = [
        'order' => 'An existing order',
        'gift' => 'Choosing a gift',
        'artist' => 'Artist booking / joining as an artist',
        'privacy' => 'Privacy request',
        'other' => 'Something else',
    ];

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', 'not_regex:/[\r\n]/'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32', new ValidPhoneNumber],
            'subject' => ['required', 'string', 'in:'.implode(',', array_keys(self::SUBJECTS))],
            'order' => ['nullable', 'string', 'max:40', 'not_regex:/[\r\n]/'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'website' => ['nullable', 'size:0'],
        ]);

        $message = [
            'name' => trim($data['name']),
            'email' => strtolower(trim($data['email'])),
            'phone' => trim((string) ($data['phone'] ?? '')),
            'subject' => $data['subject'],
            'subjectLabel' => self::SUBJECTS[$data['subject']],
            'order' => trim((string) ($data['order'] ?? '')),
            'message' => trim($data['message']),
        ];

        Mail::to((string) config('mail.contact.address'))->send(new ContactMessage($message));

        return back()->with('success', 'Thank you. Your message has been sent to Kima Care.');
    }
}
