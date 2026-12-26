<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class SignUpController extends Controller
{
    /**
     * Handle free trial onboarding for a new Tenant Organization with optional verification document.
     *
     * Validates file upload:
     * - JPEG, JPG, PNG: Maximum 2MB
     * - PDF: Maximum 6MB
     */
    public function signUpFree(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'], // Organization / Workspace Name
            'admin_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'phone' => ['nullable', 'string', 'max:50'],
            'license_no' => ['nullable', 'string', 'max:100'],
            // Conditional file validation: PDF max 6MB (6144 KB), Images max 2MB (2048 KB)
            'file' => [
                'nullable',
                'file',
                'mimes:jpeg,png,jpg,pdf',
                'max:6144',
                function ($attribute, $value, $fail) {
                    if (
                        $value &&
                        in_array(strtolower($value->getClientOriginalExtension()), ['jpeg', 'jpg', 'png']) &&
                        $value->getSize() > 2048 * 1024
                    ) {
                        $fail('Image size must not exceed 2MB.');
                    }
                },
            ],
        ], [
            'file.mimes' => 'The document must be a file of type: jpeg, png, jpg, pdf.',
            'file.max' => 'The document size must not exceed 6MB for PDF.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors(),
            ], 422);
        }

        return DB::transaction(function () use ($request) {
            // Generate unique slug
            $baseSlug = Str::slug($request->name);
            if ($baseSlug === '') {
                $baseSlug = 'tenant';
            }
            $slug = $baseSlug;
            $counter = 1;
            while (Tenant::where('slug', $slug)->exists()) {
                $slug = "{$baseSlug}-{$counter}";
                $counter++;
            }

            // Handle optional uploaded document
            $documentPath = null;
            if ($request->hasFile('file') && $request->file('file')->isValid()) {
                $documentPath = $request->file('file')->store('tenant_documents', 'public');
            }

            // 1. Create Tenant
            $tenant = Tenant::create([
                'name' => $request->name,
                'slug' => $slug,
                'phone' => $request->phone,
                'email' => $request->email,
                'license_no' => $request->license_no,
                'document_path' => $documentPath,
                'plan' => 'free_trial',
                'trial_ends_at' => Carbon::now()->addDays(30),
                'status' => 'active',
            ]);

            // 2. Create Admin User for this tenant
            $user = User::create([
                'tenant_id' => $tenant->id,
                'name' => $request->admin_name,
                'email' => $request->email,
                'password' => Hash::make($request->password),
            ]);

            // Assign Admin role
            $adminRole = Role::where('name', 'Admin')
                ->orWhere('slug', 'admin')
                ->first();

            if ($adminRole) {
                $user->roles()->syncWithoutDetaching([$adminRole->id]);
            }

            // 3. Generate Passport Auth Token
            $token = $user->createToken('auth_token')->accessToken;

            // 4. Audit Logging
            ActivityLog::record(
                action: 'tenant_signup_free',
                description: "Organization [{$tenant->name}] signed up for a free trial",
                subject: $tenant,
                properties: [
                    'admin_name' => $user->name,
                    'email' => $user->email,
                    'has_document' => ! empty($documentPath),
                    'document_path' => $documentPath,
                ]
            );

            return response()->json([
                'success' => true,
                'message' => "Welcome! [{$tenant->name}] has been created with a 30-day Free Trial.",
                'data' => [
                    'tenant' => $tenant,
                    'user' => $user->load(['roles', 'tenant']),
                    'token' => $token,
                    'token_type' => 'Bearer',
                ],
            ], 201);
        });
    }
}
