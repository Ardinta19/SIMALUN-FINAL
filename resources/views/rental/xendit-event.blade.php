@extends('layouts.admin')
@section('back', route('admin.xendit.review'))
@section('title', 'Data event Xendit test')
@section('crumbs')<a href="{{ route('admin.xendit.review') }}">Peninjauan Xendit</a><span class="adm-crumbs__sep">/</span><strong>Event #{{ $event->id }}</strong>@endsection
@section('content')
<div class="adm-page-head"><div class="adm-page-head__text"><span class="adm-kicker">Mode uji · terbatas</span><h1>Event #{{ $event->id }}</h1><p class="adm-page-sub">{{ $event->event_name }} · {{ $event->state }}</p></div></div>
<div class="adm-note adm-note--warn">Data ini dapat memuat informasi pribadi. Jangan bagikan isi event atau kredensial. Event saja bukan bukti pembayaran telah dicatat.</div>
<section class="adm-card adm-mt-gap"><h2>Body yang diterima</h2><pre style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $event->payload }}</pre></section>
@endsection
