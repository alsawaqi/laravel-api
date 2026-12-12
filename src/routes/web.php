<?php

use App\Models\User;
use App\Mail\TestEmail;
use App\Mail\TestQueuedMail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

Route::get('/dev/test-queued-email', function () {
    $to = request('to', 'PUT_YOUR_EMAIL_HERE');
    Mail::to($to)->queue(new TestQueuedMail('If you received this, your queue + worker are working 🎉'));
    return response()->json(['queued' => true, 'to' => $to]);
});
