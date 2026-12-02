<?php

namespace App\Http\Controllers\Nvan\Concerns;

use Illuminate\Http\Request;

trait ResolvesNvanCompany
{
    protected function resolveCompanyUuid(Request $request): ?string
    {
        $user = $request->user();
        if ($user !== null && !empty($user->company_uuid)) {
            return (string) $user->company_uuid;
        }

        $header = $request->header('Company-Uuid');

        return is_string($header) && $header !== '' ? $header : null;
    }
}
