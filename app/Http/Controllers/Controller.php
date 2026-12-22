<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Dasar semua controller. Logika bisnis ada di app/Services; controller hanya menerjemahkan
 * request ke Service dan hasilnya ke respons (JSON untuk Api\V1, Inertia untuk Web).
 */
abstract class Controller
{
    protected function pengguna(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
