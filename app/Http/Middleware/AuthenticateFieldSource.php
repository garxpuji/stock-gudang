<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateFieldSource
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->isSecure(), 403, 'Gunakan HTTPS.');
        $source = $request->route('source');
        $config = config('services.field.'.$source);
        $token = (string) $config['token'];
        $other = config('services.field.'.($source === 'PSB' ? 'MTC' : 'PSB').'.token');
        abort_unless(filled($config['instance']) && strlen($token) >= 32 && $token !== $other
            && hash_equals($token, (string) $request->bearerToken()), 401);

        $externalId = $request->header('X-Field-Account');
        abort_unless(is_string($externalId) && filled($externalId) && strlen($externalId) <= 255, 403);
        $now = now();
        $account = DB::table('field_accounts as a')->join('field_technicians as t', 't.id', 'a.technician_id')
            ->where('t.is_active', true)->where('a.source', $source)->where('a.instance', $config['instance'])
            ->where('a.external_id', $externalId)->where('a.valid_from', '<=', $now)
            ->where(fn ($q) => $q->whereNull('a.valid_until')->orWhere('a.valid_until', '>', $now))
            ->get(['a.*'])->filter(fn ($a) => $a->external_id === $externalId && $a->instance === $config['instance'] && $a->source === $source);
        abort_unless($account->count() === 1, 403, 'Akun belum terhubung ke satu teknisi aktif.');
        $request->attributes->set('field_account', $account->first());

        $request->validate(['technician_id' => 'missing', 'field_account_id' => 'missing', 'picked_up_by' => 'missing']);

        return $next($request);
    }
}
