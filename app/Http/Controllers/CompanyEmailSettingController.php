<?php

namespace App\Http\Controllers;

use App\Http\Requests\CompanyEmailSettingRequest;
use App\Services\CompanyEmailSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompanyEmailSettingController extends Controller
{
    public function show(Request $request, CompanyEmailSettings $settings): JsonResponse
    {
        return response()->json($settings->read($request->user(), $request->integer('company_id')))->header('Cache-Control', 'no-store');
    }

    public function store(CompanyEmailSettingRequest $request, CompanyEmailSettings $settings): JsonResponse
    {
        return response()->json($settings->save($request->user(), $request->validated()))->header('Cache-Control', 'no-store');
    }

    public function test(CompanyEmailSettingRequest $request, CompanyEmailSettings $settings): JsonResponse
    {
        return response()->json($settings->test($request->user(), $request->validated()))->header('Cache-Control', 'no-store');
    }
}
