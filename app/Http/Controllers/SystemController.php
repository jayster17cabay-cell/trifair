<?php

namespace App\Http\Controllers;

use App\Models\Operator;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

class SystemController extends Controller
{
    public function cleanup()
    {
        if (!app()->environment('local')) {
            abort(404);
        }
        $token = (string) config('services.cleanup_token');
        if ($token === '' || !hash_equals($token, (string) request('token'))) {
            abort(404);
        }
        $output = '';
        $email = request('email');
        if ($email) {
            $user = User::where('email', $email)->first();
            if ($user) {
                Operator::where('user_id', $user->id)->delete();
                $user->delete();
                $output .= "Deleted user + operator for: $email\n";
            } else {
                $output .= "No user found with email: $email\n";
            }
        } else {
            $deleted = 0;
            Operator::with('user')->whereIn('status', ['pending', 'rejected'])->chunk(50, function ($operators) use (&$deleted) {
                foreach ($operators as $op) {
                    if ($op->user && $op->user->role === 'operator') {
                        $op->user->delete();
                    }
                    $op->delete();
                    $deleted++;
                }
            });
            $output .= "Deleted $deleted pending/rejected operators and their users.\n";
        }
        return '<pre>' . $output . '</pre>';
    }

    public function setup()
    {
        if (!app()->environment('local')) {
            abort(404);
        }
        $output = '';
        try {
            Artisan::call('migrate');
            $output .= Artisan::output() . "\n";
        } catch (\Exception $e) {
            $output .= 'Migration Error: ' . $e->getMessage() . "\n";
        }
        try {
            DB::statement("DELETE FROM users WHERE role = 'operator' AND id NOT IN (SELECT user_id FROM operators)");
            $output .= "Orphaned users cleaned up.\n";
        } catch (\Exception $e) {
            $output .= 'Cleanup Error: ' . $e->getMessage() . "\n";
        }
        return '<pre>' . $output . '</pre>';
    }

    public function setupFresh()
    {
        if (!app()->environment('local')) {
            abort(404);
        }
        $output = '';
        try {
            Artisan::call('migrate:fresh', ['--seed' => true]);
            $output .= Artisan::output() . "\n";
        } catch (\Exception $e) {
            $output .= 'Migration Error: ' . $e->getMessage() . "\n";
        }
        return '<pre>' . $output . '</pre>';
    }
}
