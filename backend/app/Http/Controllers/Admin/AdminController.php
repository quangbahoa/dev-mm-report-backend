<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AdminController extends Controller
{
    public function login(Request $request)
    {
        $credentials = $request->only(['account', 'password']);

        $admin = Admin::where('name', $credentials['account'])->first();

        if (! $admin || ! Hash::check($credentials['password'], $admin->password)) {
            return api_error('Tài khoản hoặc mật khẩu không đúng');
        }

        return api_response($admin->withJwtAuth());
    }

    public function authFail()
    {
        return api_error('Vui lòng đăng nhập trước', 401);
    }
}
