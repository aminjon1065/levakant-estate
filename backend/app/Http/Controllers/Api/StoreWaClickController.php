<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WaClick;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

class StoreWaClickController extends Controller
{
    public function __invoke(Request $request): Response
    {
        // sendBeacon шлёт JSON как text/plain, поэтому тело разбираем сами.
        $input = $request->all();
        if ($input === []) {
            $decoded = json_decode($request->getContent(), true);
            $input = is_array($decoded) ? $decoded : [];
        }

        $utm = ['nullable', 'string', 'max:100'];
        $data = Validator::make($input, [
            'code' => ['required', 'string', 'regex:/^[ACDEFGHJKMNPQRTUVWXY34679]{4}$/'],
            'page' => ['nullable', 'string', 'max:255'],
            'unit_code' => ['nullable', 'string', 'max:10'],
            'layout' => ['nullable', 'string', 'max:20'],
            'utm_source' => $utm,
            'utm_medium' => $utm,
            'utm_campaign' => $utm,
            'utm_content' => $utm,
            'utm_term' => $utm,
        ])->validate();

        WaClick::create($data);

        return response()->noContent();
    }
}
