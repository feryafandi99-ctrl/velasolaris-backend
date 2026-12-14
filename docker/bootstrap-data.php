<?php

require __DIR__ . '/../vendor/autoload.php';

$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;

if (Product::count() === 0) {
    echo "Seeding initial VelaSolaris catalog...\n";
    Artisan::call('db:seed', ['--force' => true]);
    echo trim(Artisan::output()) . "\n";
}

$adminEmail = strtolower(trim((string) env('ADMIN_EMAIL', '')));
if ($adminEmail !== '' && filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
    $admin = User::where('email', $adminEmail)->first();
    if ($admin) {
        if ($admin->role !== 'admin' || !$admin->email_verified_at) {
            $admin->forceFill([
                'role' => 'admin',
                'email_verified_at' => $admin->email_verified_at ?: now(),
            ])->save();
            echo "Ensured admin role for {$adminEmail}\n";
        }
    } else {
        $admin = User::create([
            'name' => 'Admin VelaSolaris',
            'email' => $adminEmail,
            'password' => null,
            'role' => 'admin',
        ]);
        $admin->forceFill(['email_verified_at' => now()])->save();
        echo "Created initial admin account {$adminEmail}\n";
    }
}
