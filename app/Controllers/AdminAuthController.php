<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\AdminModel;
use App\Services\AuthService;

final class AdminAuthController
{
    public function showLogin(Request $request): void
    {
        if (!Database::isSchemaReady() || AdminModel::countAll() === 0) {
            Response::redirect(url('/install'));
        }
        if (AuthService::check()) {
            Response::redirect(url('/admin'));
        }

        Response::html(View::render('admin/login', [
            'pageTitle' => 'Staff sign in — LightYearTech Library',
            'error' => Session::flash('error'),
            'success' => Session::flash('success'),
        ], null));
    }

    public function login(Request $request): void
    {
        $identifier = trim((string)$request->post('identifier', ''));
        $password = (string)$request->post('password', '');

        if ($identifier === '' || $password === '') {
            Session::flash('error', 'Please enter your username/email and password.');
            Response::redirect(url('/admin/login'));
        }

        $result = AuthService::attempt($identifier, $password, $request->ip(), $request->userAgent());
        if (!$result['ok']) {
            Session::flash('error', $result['error'] ?? 'Authentication failed.');
            Response::redirect(url('/admin/login'));
        }

        Response::redirect(url('/admin'));
    }

    public function logout(Request $request): void
    {
        AuthService::logout($request->ip(), $request->userAgent());
        Response::redirect(url('/admin/login'));
    }
}
