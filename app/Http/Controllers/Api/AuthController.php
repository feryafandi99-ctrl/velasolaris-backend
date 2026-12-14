<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EmailVerificationCode;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

class AuthController extends Controller
{
    private const BLOCKED_EMAIL_DOMAINS = [
        'example.com',
        'example.org',
        'example.net',
        'test.com',
        'invalid.com',
        'localhost',
        'mailinator.com',
        'yopmail.com',
        'tempmail.com',
        'temp-mail.org',
        'guerrillamail.com',
        '10minutemail.com',
        'trashmail.com',
        'fakeinbox.com',
        'dispostable.com',
        'getnada.com',
    ];

    private const TYPO_EMAIL_DOMAINS = [
        'gamil.com',
        'gmial.com',
        'gmai.com',
        'gmal.com',
        'gmail.co',
        'gmail.cm',
        'gmail.con',
        'yaho.com',
        'yhoo.com',
        'outlok.com',
        'hotmal.com',
    ];

    private function validateRegistrableEmail(string $email): void
    {
        $parts = explode('@', $email);
        if (count($parts) !== 2) {
            throw ValidationException::withMessages([
                'email' => ['Format alamat email tidak valid.'],
            ]);
        }

        $localPart = $parts[0];
        $domain = strtolower(trim($parts[1]));

        if ($localPart === '' || $domain === '' || !str_contains($domain, '.')) {
            throw ValidationException::withMessages([
                'email' => ['Gunakan alamat email yang lengkap dan valid (contoh: nama@gmail.com).'],
            ]);
        }

        if (in_array($domain, self::TYPO_EMAIL_DOMAINS, true)) {
            throw ValidationException::withMessages([
                'email' => ["Periksa kembali ejaan domain \"@{$domain}\". Gunakan domain resmi seperti @gmail.com."],
            ]);
        }

        if (in_array($domain, self::BLOCKED_EMAIL_DOMAINS, true)) {
            throw ValidationException::withMessages([
                'email' => ['Gunakan alamat Gmail atau email asli yang aktif, bukan email contoh/sementara.'],
            ]);
        }

        if (function_exists('checkdnsrr')) {
            $hasMxOrA = @checkdnsrr($domain, 'MX') || @checkdnsrr($domain, 'A');
            if (!$hasMxOrA && @checkdnsrr('gmail.com', 'MX')) {
                throw ValidationException::withMessages([
                    'email' => ["Domain email \"@{$domain}\" tidak aktif atau tidak dapat menerima email."],
                ]);
            }
        }
    }

    public function sendRegisterOtp(Request $request)
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email:rfc|max:255',
            'phone' => 'nullable|string|max:30',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $email = $validated['email'];
        $this->validateRegistrableEmail($email);

        if (User::where('email', $email)->exists()) {
            throw ValidationException::withMessages([
                'email' => ['Email ini sudah terdaftar. Silakan masuk lewat tab Masuk.'],
            ]);
        }

        $latest = EmailVerificationCode::where('email', $email)
            ->latest('id')
            ->first();

        if ($latest && $latest->created_at) {
            $elapsed = (int) now()->diffInSeconds($latest->created_at, true);
            if ($elapsed < 45) {
                $wait = 45 - $elapsed;
                throw ValidationException::withMessages([
                    'email' => ["Tunggu {$wait} detik sebelum mengirim ulang kode verifikasi."],
                ]);
            }
        }

        $otp = (string) random_int(100000, 999999);
        $nameSafe = htmlspecialchars(trim($validated['name']), ENT_QUOTES, 'UTF-8');

        $record = null;
        DB::transaction(function () use ($email, $otp, &$record) {
            EmailVerificationCode::where('email', $email)->delete();
            $record = EmailVerificationCode::create([
                'email' => $email,
                'code_hash' => Hash::make($otp),
                'attempts' => 0,
                'expires_at' => now()->addMinutes(10),
            ]);
        });

        $mailer = config('mail.default', 'log');
        $smtpUser = trim((string) config('mail.mailers.smtp.username'));
        $smtpPass = trim((string) config('mail.mailers.smtp.password'));
        if (
            $mailer === 'smtp' &&
            (
                $smtpUser === '' ||
                $smtpPass === '' ||
                $smtpUser === 'emailanda@gmail.com' ||
                $smtpPass === 'sandi-app-16-karakter-tanpa-spasi'
            )
        ) {
            $record?->delete();

            return response()->json([
                'message' => 'SMTP Gmail di backend/.env masih berisi contoh/kosong. Ganti MAIL_USERNAME dengan Gmail pengirim & MAIL_PASSWORD dengan App Password 16 huruf Google, lalu restart php artisan serve.',
            ], 500);
        }

        $htmlBody = <<<HTML
<div style="font-family:Segoe UI,Arial,sans-serif;max-width:520px;margin:0 auto;padding:24px;border:1px solid #e2e8f0;border-radius:14px;background:#ffffff;">
  <p style="margin:0 0 8px;font-size:12px;font-weight:700;letter-spacing:0.06em;text-transform:uppercase;color:#d97706;">VelaSolaris • Smart Energy Architect</p>
  <h2 style="margin:0 0 12px;font-size:20px;color:#0f172a;">Kode Verifikasi Pendaftaran Akun</h2>
  <p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#475569;">Halo <strong>{$nameSafe}</strong>, gunakan kode 6 digit berikut untuk memverifikasi alamat email Anda dan menyelesaikan pendaftaran akun VelaSolaris:</p>
  <div style="margin:20px 0;padding:16px;border-radius:12px;background:#fffbeb;border:1px solid #fde68a;text-align:center;">
    <span style="font-family:Consolas,monospace;font-size:32px;font-weight:800;letter-spacing:10px;color:#0f172a;">{$otp}</span>
  </div>
  <p style="margin:0;font-size:12px;line-height:1.6;color:#64748b;">Kode ini berlaku selama <strong>10 menit</strong>. Jangan bagikan kode ini kepada siapa pun.</p>
</div>
HTML;

        try {
            Mail::html($htmlBody, function ($message) use ($email) {
                $message->to($email)
                    ->subject('Kode Verifikasi Pendaftaran VelaSolaris');
            });
        } catch (Throwable $e) {
            $record?->delete();
            $errMsg = $e->getMessage();
            Log::error('Register OTP Mail Error', [
                'email' => $email,
                'error' => $errMsg,
            ]);

            $userMessage = str_contains($errMsg, '535') || str_contains($errMsg, 'BadCredentials')
                ? 'Login SMTP Gmail ditolak Google. Pastikan MAIL_PASSWORD di backend/.env diisi App Password 16 huruf Google (bukan password biasa), lalu restart php artisan serve.'
                : 'Gagal mengirim email verifikasi. Periksa pengaturan mail server (SMTP) atau koneksi internet.';

            return response()->json([
                'message' => $userMessage,
            ], 500);
        }

        $deliveryMode = $mailer === 'log' ? 'log' : 'email';

        return response()->json([
            'message' => $deliveryMode === 'email'
                ? "Kode verifikasi 6 digit telah dikirim ke {$email}. Cek Kotak Masuk atau folder Spam."
                : "Kode verifikasi tercatat di server log lokal (MAIL_MAILER=log). Aktifkan SMTP Gmail di backend/.env agar masuk ke inbox {$email}.",
            'email' => $email,
            'delivery_mode' => $deliveryMode,
            'expires_in_seconds' => 600,
        ]);
    }

    public function register(Request $request)
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email:rfc|max:255',
            'phone' => 'nullable|string|max:30',
            'password' => 'required|string|min:8|confirmed',
            'otp_code' => 'required|digits:6',
        ]);

        $email = $validated['email'];
        $this->validateRegistrableEmail($email);

        if (User::where('email', $email)->exists()) {
            throw ValidationException::withMessages([
                'email' => ['Email ini sudah terdaftar. Silakan masuk di tab Masuk.'],
            ]);
        }

        $record = EmailVerificationCode::where('email', $email)
            ->latest('id')
            ->first();

        if (!$record || $record->expires_at->isPast()) {
            throw ValidationException::withMessages([
                'otp_code' => ['Kode verifikasi tidak ditemukan atau sudah kedaluwarsa. Klik Kirim Ulang Kode.'],
            ]);
        }

        if ($record->attempts >= 5) {
            throw ValidationException::withMessages([
                'otp_code' => ['Terlalu banyak percobaan salah. Silakan kirim ulang kode verifikasi baru.'],
            ]);
        }

        if (!Hash::check($validated['otp_code'], $record->code_hash)) {
            $record->increment('attempts');

            throw ValidationException::withMessages([
                'otp_code' => ['Kode verifikasi 6 digit tidak sesuai. Periksa kembali email Anda.'],
            ]);
        }

        $user = DB::transaction(function () use ($validated, $email) {
            $created = User::create([
                'name' => trim($validated['name']),
                'email' => $email,
                'phone' => trim((string) ($validated['phone'] ?? '')) ?: null,
                'password' => $validated['password'],
                'role' => 'customer',
            ]);
            $created->forceFill(['email_verified_at' => now()])->save();

            EmailVerificationCode::where('email', $email)->delete();

            return $created->fresh();
        });

        $token = $user->createToken('auth-token')->plainTextToken;

        return response()->json([
            'message' => 'Pendaftaran & verifikasi email berhasil.',
            'user' => $user,
            'token' => $token,
        ], 201);
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $email = strtolower(trim($credentials['email']));
        $existingUser = User::where('email', $email)->first();

        if ($existingUser && empty($existingUser->password)) {
            throw ValidationException::withMessages([
                'email' => ['Akun ini menggunakan autentikasi Google. Silakan masuk lewat tombol Google.'],
            ]);
        }

        if (!Auth::attempt(['email' => $email, 'password' => $credentials['password']])) {
            throw ValidationException::withMessages([
                'email' => ['Email atau password salah.'],
            ]);
        }

        $user = User::where('email', $email)->firstOrFail();

        $token = $user->createToken('auth-token')->plainTextToken;

        return response()->json([
            'message' => 'Login berhasil.',
            'user' => $user,
            'token' => $token,
        ]);
    }

    public function googleAuth(Request $request)
    {
        $validated = $request->validate([
            'credential' => 'required|string',
            'admin_only' => 'nullable|boolean',
        ]);
        $adminOnly = (bool) ($validated['admin_only'] ?? false);

        $googleClientId = trim((string) config('services.google.client_id'));
        if ($googleClientId === '') {
            return response()->json([
                'message' => 'Google Client ID belum dikonfigurasi pada server.',
            ], 500);
        }

        try {
            $response = Http::timeout(10)->get('https://oauth2.googleapis.com/tokeninfo', [
                'id_token' => $validated['credential'],
            ]);
        } catch (Throwable $e) {
            Log::error('Google tokeninfo request error', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Gagal menghubungi layanan verifikasi Google. Coba lagi sesaat.',
            ], 502);
        }

        if ($response->failed()) {
            return response()->json([
                'message' => 'Token Google tidak valid atau telah kedaluwarsa.',
            ], 401);
        }

        $payload = $response->json();
        $audience = (string) ($payload['aud'] ?? '');
        $issuer = (string) ($payload['iss'] ?? '');
        $emailVerified = filter_var($payload['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $expiresAt = isset($payload['exp']) ? (int) $payload['exp'] : null;

        if (
            $audience !== $googleClientId ||
            !in_array($issuer, ['https://accounts.google.com', 'accounts.google.com'], true) ||
            !$emailVerified ||
            ($expiresAt !== null && $expiresAt <= time())
        ) {
            return response()->json([
                'message' => 'Verifikasi akun Google tidak sesuai atau sudah kedaluwarsa.',
            ], 401);
        }

        $googleId = trim((string) ($payload['sub'] ?? ''));
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $name = trim((string) ($payload['name'] ?? ''));
        $avatar = trim((string) ($payload['picture'] ?? '')) ?: null;

        if ($googleId === '' || $email === '') {
            return response()->json([
                'message' => 'Data akun Google tidak lengkap.',
            ], 422);
        }

        if ($adminOnly) {
            $adminCandidate = User::where('google_id', $googleId)->first()
                ?: User::where('email', $email)->first();

            if (!$adminCandidate || $adminCandidate->role !== 'admin') {
                return response()->json([
                    'message' => 'Akses ditolak. Akun Google ini bukan akun Admin VelaSolaris.',
                ], 403);
            }
        }

        [$user, $isNewUser] = DB::transaction(function () use ($googleId, $email, $name, $avatar) {
            $existing = User::where('google_id', $googleId)->first()
                ?: User::where('email', $email)->first();

            if ($existing) {
                $existing->forceFill([
                    'google_id' => $existing->google_id ?: $googleId,
                    'avatar' => $avatar ?: $existing->avatar,
                    'email_verified_at' => $existing->email_verified_at ?: now(),
                    'name' => $existing->name ?: ($name ?: explode('@', $email)[0]),
                ])->save();

                return [$existing->fresh(), false];
            }

            $created = User::create([
                'name' => $name ?: explode('@', $email)[0],
                'email' => $email,
                'google_id' => $googleId,
                'avatar' => $avatar,
                'password' => null,
                'role' => 'customer',
            ]);
            $created->forceFill(['email_verified_at' => now()])->save();

            return [$created->fresh(), true];
        });

        $token = $user->createToken('google-auth-token')->plainTextToken;

        return response()->json([
            'message' => $isNewUser
                ? 'Pendaftaran dan login dengan Google berhasil.'
                : 'Login dengan Google berhasil.',
            'user' => $user,
            'token' => $token,
            'is_new_user' => $isNewUser,
        ], $isNewUser ? 201 : 200);
    }

    public function me(Request $request)
    {
        return response()->json([
            'user' => $request->user(),
        ]);
    }

    public function updateProfile(Request $request)
    {
        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'phone' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:1000',
            'city' => 'nullable|string|max:100',
            'province' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:20',
        ]);

        $updates = [];
        foreach (['name', 'phone', 'address', 'city', 'province', 'postal_code'] as $field) {
            if (array_key_exists($field, $validated)) {
                $trimmed = trim((string) ($validated[$field] ?? ''));
                $updates[$field] = $trimmed !== '' ? $trimmed : ($field === 'name' ? $request->user()->name : null);
            }
        }

        $user = $request->user();
        $user->forceFill($updates)->save();

        return response()->json([
            'message' => 'Profil berhasil diperbarui.',
            'user' => $user->fresh(),
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Logout berhasil.',
        ]);
    }
}
