<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class ValidasiJsonBody
{
    public function handle(Request $request, Closure $next): mixed
    {
        $isi = $request->getContent();

        if ($isi !== '' && $request->isJson()) {
            json_decode($isi);

            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new BadRequestHttpException('Format JSON tidak valid.');
            }
        }

        return $next($request);
    }
}