<?php

namespace App\Http\Controllers;

use App\Services\XenditWebhookInbox;
use App\Support\XenditWebhookToken;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Endpoint fondasi, tertutup secara default dan belum untuk transaksi nyata. */
final class XenditWebhookController extends Controller
{
    public function __invoke(Request $request, XenditWebhookInbox $inbox): Response
    {
        // Tidak ada env/config publik yang mengaktifkan ini. Mengatur boolean
        // internal saja tidak membuktikan test key, scheduler, atau rekonsiliasi.
        if (config('xendit.internal_webhook_enabled') !== true) {
            return $this->reply(503);
        }
        $business = config('xendit.internal_business_id');
        $token = config('xendit.internal_callback_token');
        if (! is_string($business) || $business === '' || ! is_string($token) || $token === '') {
            return $this->reply(503);
        }
        $headerValues = $request->headers->all('x-callback-token');
        if (! XenditWebhookToken::matches($token, $headerValues)) {
            return $this->reply(401);
        }
        try {
            // getContent() memakai body asli, bukan JSON yang sudah diparsing,
            // sehingga retry identik dapat dideteksi dan tidak mengubah bukti.
            $inbox->receive($request->getContent(), $business, $token, $headerValues);
        } catch (DomainException) {
            return $this->reply(400);
        }
        // Galat DB/enkripsi tidak ditangkap sebagai sukses. Inbox memulai dan
        // commit transaksinya sendiri sebelum jawaban ini diberikan.
        return $this->reply(204);
    }

    private function reply(int $status): Response
    {
        return response('', $status, ['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
