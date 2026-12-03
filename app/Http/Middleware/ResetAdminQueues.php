<?php

namespace App\Http\Middleware;

use App\Support\AdminQueues;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Jangan memakai hasil hitung antrean dari permintaan sebelumnya. */
class ResetAdminQueues
{
    public function handle(Request $request, Closure $next): Response
    {
        AdminQueues::forget();

        try {
            return $next($request);
        } finally {
            // Termasuk jika middleware/controller melempar galat: proses yang
            // bertahan lama tidak boleh membawa angka lama ke permintaan lain.
            AdminQueues::forget();
        }
    }
}
