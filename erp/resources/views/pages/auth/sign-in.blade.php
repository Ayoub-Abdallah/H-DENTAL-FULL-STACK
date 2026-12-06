<?php

use App\Classes\Hook;
use App\Classes\Output;
use App\Events\AfterLoginFieldsEvent;
use App\Events\BeforeLoginFieldsEvent;
use App\Events\RenderLoginFooterEvent;

$hdLogo         =   app( \App\Services\HDental\CompanyService::class )->appLogo();
$hdStoreName    =   ns()->option->get( 'ns_store_name', 'H Dental Products' );
?>
@extends( 'layout.base' )

@section( 'layout.base.body' )
    <div id="page-container" class="hd-auth relative h-full w-full flex overflow-y-auto">
        <div class="hidden lg:flex lg:w-[46%] p-6">
            <div class="hd-auth-brand relative w-full rounded-[32px] overflow-hidden flex flex-col justify-between p-12 text-white">
                <div class="flex items-center gap-3">
                    <img src="{{ asset( 'images/hdental/logo-white.png' ) }}" alt="" class="h-12 w-12 object-contain drop-shadow-[0_4px_14px_rgba(0,0,0,0.3)]">
                    <div class="leading-tight font-bold text-xl max-w-[200px]">{{ $hdStoreName }}</div>
                </div>
                <div class="relative z-10 max-w-md">
                    <h1 class="text-[40px] leading-[1.1] font-bold tracking-tight">Gestion commerciale, point de vente & stock</h1>
                    <p class="mt-4 text-white/85 text-[17px]">Produits, achats & import, devis, bons de livraison, factures et paiements — réunis dans une seule plateforme.</p>
                    <ul class="mt-8 grid grid-cols-2 gap-3 text-[14px]">
                        <li class="flex items-center gap-2"><i class="las la-check-circle text-xl"></i> Stock & lots</li>
                        <li class="flex items-center gap-2"><i class="las la-check-circle text-xl"></i> Point de vente</li>
                        <li class="flex items-center gap-2"><i class="las la-check-circle text-xl"></i> Devis & factures</li>
                        <li class="flex items-center gap-2"><i class="las la-check-circle text-xl"></i> Créances clients</li>
                    </ul>
                </div>
                <div class="hd-auth-teeth" aria-hidden="true">
                    <span class="hd-auth-teeth-glow"></span>
                    <img src="{{ asset( 'images/hdental/auth-teeth.webp' ) }}" alt="">
                </div>
                <div class="relative z-10 text-sm text-white/70">Your trusted partner in dental supplies.</div>
            </div>
        </div>
        <div class="flex-auto flex items-center justify-center p-6">
            <div id="sign-in-box" class="w-full max-w-[420px]">
                <div class="flex items-center gap-3 mb-8 lg:hidden">
                    <img src="{{ $hdLogo }}" alt="" class="h-12 w-12 object-contain">
                    <div class="leading-tight font-bold text-lg hd-navy max-w-[180px]">{{ $hdStoreName }}</div>
                </div>
                <h2 class="text-[30px] font-bold hd-navy tracking-tight">Connexion</h2>
                <p class="hd-muted mt-1 mb-6">Identifiez-vous pour accéder à votre espace.</p>
                <x-session-message></x-session-message>
                {!! Output::dispatch( BeforeLoginFieldsEvent::class ) !!}
                @include( '/common/auth/sign-in-form' )
                {!! Output::dispatch( AfterLoginFieldsEvent::class ) !!}
                <p class="text-xs hd-muted mt-8 text-center">© {{ date( 'Y' ) }} {{ $hdStoreName }} · Réalisé par ORIZON</p>
            </div>
        </div>
    </div>
@endsection

@section( 'layout.base.footer' )
    @parent
    {!! Output::dispatch( RenderLoginFooterEvent::class ) !!}
    @vite([ 'resources/ts/auth.ts' ])
@endsection
