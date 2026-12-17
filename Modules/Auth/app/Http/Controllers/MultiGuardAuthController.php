<?php

declare(strict_types=1);

namespace Modules\Auth\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Modules\Auth\Http\Requests\AdminLoginRequest;
use Modules\Auth\Http\Requests\GuardLoginRequest;
use Modules\Auth\Http\Requests\RegisterAgentRequest;
use Modules\Auth\Http\Requests\RegisterParentRequest;
use Modules\Auth\Http\Requests\RegisterStudentRequest;
use Modules\Auth\Http\Requests\RegisterTeacherRequest;
use Modules\Auth\Http\Requests\StudentCodeLoginRequest;
use Modules\Auth\Http\Requests\VerifyAdmin2FARequest;
use Modules\Auth\Repositories\Contracts\GuardIdentityRepositoryInterface;
use Modules\Auth\Services\AbstractGuardAuthService;
use Modules\Auth\Services\AdminAuthService;
use Modules\Auth\Services\AgentAuthService;
use Modules\Auth\Services\GuardAuthServiceResolver;
use Modules\Auth\Services\ParentAuthService;
use Modules\Auth\Services\StudentAuthService;
use Modules\Auth\Services\TeacherAuthService;
use Modules\Shared\Contracts\AuditLoggerContract;
use Modules\Shared\Enums\GuardType;
use Modules\Shared\Http\Controllers\BaseApiController;
use Modules\Shared\Support\IdentityNormalizer;

class MultiGuardAuthController extends BaseApiController
{
    public function __construct(
        private readonly AgentAuthService $agentAuth,
        private readonly TeacherAuthService $teacherAuth,
        private readonly StudentAuthService $studentAuth,
        private readonly ParentAuthService $parentAuth,
        private readonly AdminAuthService $adminAuth,
        private readonly GuardAuthServiceResolver $resolver,
        private readonly GuardIdentityRepositoryInterface $identities,
        private readonly AuditLoggerContract $audit,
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
        $entryPoint = AbstractGuardAuthService::normalizeEntryPoint($data['entry_point'] ?? null, 'unified');

        return $this->ok($service->login($data['identifier'], $data['password'], $request->ip(), $entryPoint), 'Authenticated.');
    }

    public function loginStudentCode(StudentCodeLoginRequest $request): JsonResponse
    {
        $data = $request->validated();
        $entryPoint = AbstractGuardAuthService::normalizeEntryPoint($data['entry_point'] ?? null, 'unified');

        return $this->ok($this->studentAuth->login($data['student_code'], $data['password'], $request->ip(), $entryPoint), 'Student authenticated.');
    }

    public function adminLogin(AdminLoginRequest $request): JsonResponse
    {
        $data = $request->validated();
        $entryPoint = AbstractGuardAuthService::normalizeEntryPoint($data['entry_point'] ?? null, 'admin');

        return $this->ok($this->adminAuth->login($data['email'], $data['password'], $request->ip(), $entryPoint), 'Admin password verified; 2FA TOTP required.');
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
        $token = $request->attributes->get('sanctum_token');
        $entryPoint = AbstractGuardAuthService::extractEntryPoint(
            $token instanceof PersonalAccessToken ? $token : null,
            $guard === 'admin' ? 'admin' : 'unified'
        );

        return $this->ok([
            'guard' => $guard,
            'entry_point' => $entryPoint,
            'user' => $user,
        ]);
    }

    public function checkAvailability(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'min:8', 'max:20'],
        ]);

        $emailNorm = IdentityNormalizer::normalizeEmail($validated['email'] ?? null);
        $phoneE164 = IdentityNormalizer::normalizePhoneE164($validated['phone'] ?? null);

        $errors = [];
        if ($phoneE164 !== null && $this->identities->existsEmailOrPhoneAnywhere(null, $phoneE164)) {
            $errors['phone'] = ['رقم الهاتف مسجّل بالفعل بحساب آخر.'];
        }
        if ($emailNorm !== null && $this->identities->existsEmailOrPhoneAnywhere($emailNorm, null)) {
            $errors['email'] = ['البريد الإلكتروني مسجّل بالفعل بحساب آخر.'];
        }

        if ($errors !== []) {
            return response()->json([
                'success' => false,
                'message' => 'بيانات التواصل مسجّلة بالفعل بحساب آخر.',
                'errors' => $errors,
            ], 409);
        }

        return $this->ok(['available' => true], 'Available.');
    }

    public function refresh(Request $request): JsonResponse
    {
        $refreshPlain = $request->input('refresh_token');
        if (! is_string($refreshPlain) || trim($refreshPlain) === '') {
            return response()->json([
                'success' => false,
                'message' => 'Refresh token is required.',
            ], 401);
        }

        return $this->ok(AbstractGuardAuthService::refreshAccessToken($refreshPlain), 'Token refreshed.');
    }

    public function logout(Request $request): JsonResponse
    {
        $refreshPlain = is_string($request->input('refresh_token')) ? trim($request->input('refresh_token')) : null;
        $fallbackEntry = AbstractGuardAuthService::normalizeEntryPoint(
            is_string($request->input('entry_point')) ? $request->input('entry_point') : null,
            'unified'
        );

        $accessToken = null;
        if ($bearer = $request->bearerToken()) {
            $accessToken = PersonalAccessToken::findToken($bearer);
        }

        $user = $request->user() ?? $accessToken?->tokenable;
        $entryPoint = $fallbackEntry;

        if ($user && method_exists($user, 'guardType')) {
            $guard = $user->guardType();
            $service = $this->resolver->for($guard);
            $entryPoint = $service->logout($user, $accessToken, $refreshPlain);

            $this->audit->log(
                action: 'account.logout',
                actorType: $guard->value,
                actorId: (string) $user->getAuthIdentifier(),
                targetType: $guard->value,
                targetId: (string) $user->getAuthIdentifier(),
                meta: ['entry_point' => $entryPoint],
                ip: $request->ip(),
            );

            if (Auth::guard($guard->value)->check()) {
                Auth::guard($guard->value)->logout();
            }
        } else {
            if ($accessToken) {
                $entryPoint = AbstractGuardAuthService::extractEntryPoint($accessToken, $fallbackEntry);
                $accessToken->delete();
            }
            if ($refreshPlain) {
                $refreshToken = PersonalAccessToken::findToken($refreshPlain);
                if ($refreshToken) {
                    $entryPoint = AbstractGuardAuthService::extractEntryPoint($refreshToken, $entryPoint);
                    $refreshToken->delete();
                }
            }
        }

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return $this->ok([
            'logged_out' => true,
            'entry_point' => $entryPoint,
        ], 'Logged out.')
            ->withoutCookie('makan_access_token', '/');
    }
}
