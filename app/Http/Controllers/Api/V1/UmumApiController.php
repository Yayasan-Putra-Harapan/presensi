<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\LayananDasbor;
use App\Services\Referensi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UmumApiController extends ApiController
{
    public function referensi(): JsonResponse
    {
        return response()->json(['data' => Referensi::data()]);
    }

    public function dasbor(Request $request, LayananDasbor $dasbor): JsonResponse
    {
        return response()->json(['data' => $dasbor->untuk($this->pengguna($request))]);
    }
}
