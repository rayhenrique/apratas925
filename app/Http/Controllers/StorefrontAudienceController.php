<?php

namespace App\Http\Controllers;

use App\Services\StorefrontAudience;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class StorefrontAudienceController extends Controller
{
    public function __invoke(Request $request, StorefrontAudience $audience): Response
    {
        $audience->whatsappClick($request);

        return response()->noContent();
    }
}
