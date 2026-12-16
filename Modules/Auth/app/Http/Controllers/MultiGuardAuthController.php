<?php

declare(strict_types=1);

namespace Modules\Auth\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Auth\Http\Requests\AdminLoginRequest;
use Modules\Auth\Http\Requests\GuardLoginRequest;
use Modules\Auth\Http\Requests\RegisterAgentRequest;
use Modules\Auth\Http\Requests\RegisterParentRequest;
use Modules\Auth\Http\Requests\RegisterStudentRequest;
use Modules\Auth\Http\Requests\RegisterTeacherRequest;
use Modules\Auth\Http\Requests\StudentCodeLoginRequest;
use Modules\Auth\Http\Requests\VerifyAdmin2FARequest;
use Modules\Auth\Services\AbstractGuardAuthService;
use Modules\Auth\Services\AdminAuthService;
use Modules\Auth\Services\AgentAuthService;
use Modules\Auth\Services\GuardAuthServiceResolver;
use Modules\Auth\Services\ParentAuthService;
use Modules\Auth\Services\StudentAuthService;
use Modules\Auth\Services\TeacherAuthService;
use Modules\Shared\Enums\GuardType;
use Modules\Shared\Http\Controllers\BaseApiController;

class MultiGuardAuthController extends BaseApiController
{
    public function __construct(
        private readonly AgentAuthService $agentAuth,
        private readonly TeacherAuthService $teacherAuth,
        private readonly StudentAuthService $studentAuth,
        private readonly ParentAuthService $parentAuth,
        private readonly AdminAuthService $adminAuth,
        private readonly GuardAuthServiceResolver $resolver,
    ) {}

    public function registerAgent(RegisterAgentRequest $request): JsonResponse
    {
        $data = $this->agentAuth->register($request->validated(), $request->ip());

        return $this->created($data, 'Agent registered and awaiting approval.');
    }

    public function registerTeacher(RegisterTeacherRequest $request): JsonResponse
    {
        $data = $this->teacherAuth->register($request->validated(), $request->ip());

        return $this->created($data, 'Teacher registered and awaiting admin approval.');
    }

    public function registerStudent(RegisterStudentRequest $request): JsonResponse
    {
        $data = $this->studentAuth->register($request->validated(), $request->ip());

        return $this->created($data, 'Student registered.');
    }

    public function registerParent(RegisterParentRequest $request): JsonResponse
    {
        $data = $this->parentAuth->register($request->validated(), $request->ip());

        return $this->created($data, 'Parent registered.');
    }

    public function login(GuardLoginRequest $request): JsonResponse
    {
        $data = $request->validated();
        $service = $this->resolver->for(GuardType::from($data['guard']));

        return $this->ok($service->login($data['identifier'], $data['password'], $request->ip()), 'Authenticated.');
    }

    public function loginStudentCode(StudentCodeLoginRequest $request): JsonResponse
    {
        $data = $request->validated();

        return $this->ok($this->studentAuth->login($data['student_code'], $data['password'], $request->ip()), 'Student authenticated.');
    }

    public function adminLogin(AdminLoginRequest $request): JsonResponse
    {
        $data = $request->validated();

        return $this->ok($this->adminAuth->login($data['email'], $data['password'], $request->ip()), 'Admin password verified; 2FA TOTP required.');
    }

    public function verifyAdmin2fa(VerifyAdmin2FARequest $request): JsonResponse
    {
        $result = $this->adminAuth->verify2fa(
            $request->user(),
            $request->validated('code'),
            $request->attributes->get('sanctum_token'),
            $request->ip()
        );

        return $this->ok($result, 'Admin 2FA verified.');
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $guard = method_exists($user, 'guardType') ? $user->guardType()->value : null;

        return $this->ok([
            'guard' => $guard,
            'user' => $user,
        ]);
    }

    public function refresh(Request $request): JsonResponse
    {
        $validated = $request->validate(['refresh_token' => ['required', 'string']]);

        return $this->ok(AbstractGuardAuthService::refreshAccessToken($validated['refresh_token']), 'Token refreshed.');
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $service = $this->resolver->for($user->guardType());
        $service->logout($user, $request->attributes->get('sanctum_token'));

        return $this->ok(null, 'Logged out.');
    }
}
