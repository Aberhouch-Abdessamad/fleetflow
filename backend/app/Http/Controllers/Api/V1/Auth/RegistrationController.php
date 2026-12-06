<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterCompanyRequest;
use App\Http\Resources\AuthUserResource;
use App\Services\CompanyRegistrationService;
use Illuminate\Http\JsonResponse;

class RegistrationController extends Controller
{
    public function __construct(private readonly CompanyRegistrationService $registration)
    {
    }

    public function store(RegisterCompanyRequest $request): JsonResponse
    {
        $result = $this->registration->register(
            $request->companyData(),
            $request->adminData(),
            $request->file('logo'),
        );

        $token = $result['user']->createToken('registration')->plainTextToken;

        return response()->json([
            'message' => 'Registration received. Our platform team will review your company shortly.',
            'data' => [
                'token' => $token,
                'token_type' => 'Bearer',
                'user' => new AuthUserResource($result['user']->load(['company.settings', 'branch'])),
            ],
        ], 201);
    }
}
