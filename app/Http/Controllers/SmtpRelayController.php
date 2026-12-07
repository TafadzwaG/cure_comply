<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class SmtpRelayController extends Controller
{
    public function __invoke(Request $request)
    {
        $secret = (string) config('mail.mailers.polling_smtp.secret');
        $timestamp = (string) $request->header('X-Relay-Timestamp');
        $signature = (string) $request->header('X-Relay-Signature');
        abort_unless(strlen($secret) >= 32 && ctype_digit($timestamp) && abs(time() - (int) $timestamp) <= 300
            && hash_equals(hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret), $signature), 403);
        abort_unless(Cache::add('smtp-relay-request:'.hash('sha256', $signature), true, 300), 409);
        $input = $request->validate(['action' => 'required|in:claim,ack', 'nonce' => 'required|string|max:100', 'id' => 'nullable|uuid', 'lease' => 'nullable|string|size:64', 'delivered' => 'nullable|boolean']);
        if ($input['action'] === 'ack') {
            abort_unless(! empty($input['id']) && ! empty($input['lease']) && array_key_exists('delivered', $input), 422);
            $values = $input['delivered']
                ? ['delivered_at' => now(), 'payload' => null, 'last_error' => null]
                : ['available_at' => now()->addMinutes(5), 'last_error' => 'SMTP delivery failed'];
            $changed = DB::table('smtp_relay_messages')->where('id', $input['id'])->where('lease_token', $input['lease'])
                ->whereNull('delivered_at')->update($values);

            return response()->json(['acknowledged' => $changed === 1])->header('Cache-Control', 'no-store');
        }
        $message = DB::transaction(function () {
            $row = DB::table('smtp_relay_messages')->whereNull('delivered_at')->where('attempts', '<', 5)
                ->where('available_at', '<=', now())->orderBy('created_at')->lockForUpdate()->first();
            if (! $row) {
                return null;
            }
            $lease = bin2hex(random_bytes(32));
            DB::table('smtp_relay_messages')->where('id', $row->id)->update(['lease_token' => $lease, 'available_at' => now()->addMinutes(3), 'attempts' => $row->attempts + 1]);

            return ['id' => $row->id, 'lease' => $lease, 'payload' => json_decode(Crypt::decryptString($row->payload), true, 512, JSON_THROW_ON_ERROR)];
        });

        return response()->json(['message' => $message])->header('Cache-Control', 'no-store');
    }
}
