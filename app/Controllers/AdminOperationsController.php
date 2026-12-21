<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\AdminModel;
use App\Models\ReportModel;
use App\Models\RequestModel;
use App\Models\ResourceModel;
use App\Services\ActivityLogger;
use App\Services\AuthService;
use App\Services\CacheService;
use App\Services\SettingsService;
use Throwable;

final class AdminOperationsController
{
    public function requests(Request $request): void
    {
        $status = $request->query('status');
        Response::html(View::render('admin/requests', [
            'pageTitle' => 'Requests — LightYearTech Library',
            'adminUser' => AuthService::user(),
            'requests' => RequestModel::all(is_string($status) && $status !== '' ? $status : null),
            'resources' => ResourceModel::search(['per_page' => 50, 'sort' => 'recent'], true)['items'],
            'flashSuccess' => Session::flash('success'),
        ], 'layouts/admin'));
    }

    public function updateRequest(Request $request, array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        $status = (string)$request->post('status', 'pending');
        if (!in_array($status, ['pending', 'in_progress', 'fulfilled', 'rejected'], true)) {
            $status = 'pending';
        }
        $notes = trim((string)$request->post('admin_notes', ''));
        $fulfilledId = $request->post('fulfilled_resource_id') ? (int)$request->post('fulfilled_resource_id') : null;

        RequestModel::updateStatus($id, $status, $notes, $fulfilledId, (int)AuthService::id());
        ActivityLogger::log(AuthService::id(), 'request_updated', 'resource_request', $id, "Updated resource request #{$id} to {$status}", [], $request->ip(), $request->userAgent());
        Session::flash('success', 'Resource request updated.');
        Response::redirect(url('/admin/requests'));
    }

    public function reports(Request $request): void
    {
        $status = $request->query('status');
        Response::html(View::render('admin/reports', [
            'pageTitle' => 'Reports — LightYearTech Library',
            'adminUser' => AuthService::user(),
            'reports' => ReportModel::all(is_string($status) && $status !== '' ? $status : null),
            'flashSuccess' => Session::flash('success'),
        ], 'layouts/admin'));
    }

    public function resolveReport(Request $request, array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        $status = (string)$request->post('status', 'resolved');
        if (!in_array($status, ['open', 'investigating', 'resolved', 'dismissed'], true)) {
            $status = 'resolved';
        }
        $notes = trim((string)$request->post('resolution_notes', ''));
        $unpublishResourceId = (int)$request->post('unpublish_resource_id', 0);

        ReportModel::resolve($id, $status, $notes, (int)AuthService::id());
        if ($unpublishResourceId > 0) {
            ResourceModel::setStatus($unpublishResourceId, 'unpublished');
            CacheService::flush();
        }
        ActivityLogger::log(AuthService::id(), 'report_resolved', 'resource_report', $id, "Updated report #{$id} to {$status}", [], $request->ip(), $request->userAgent());
        Session::flash('success', 'Report status updated.');
        Response::redirect(url('/admin/reports'));
    }

    public function administrators(Request $request): void
    {
        Response::html(View::render('admin/administrators', [
            'pageTitle' => 'Staff accounts — LightYearTech Library',
            'adminUser' => AuthService::user(),
            'admins' => AdminModel::all(),
            'roles' => AdminModel::roles(),
            'flashSuccess' => Session::flash('success'),
            'flashError' => Session::flash('error'),
        ], 'layouts/admin'));
    }

    public function saveAdministrator(Request $request): void
    {
        $id = $request->post('id') ? (int)$request->post('id') : null;
        $fullName = trim((string)$request->post('full_name', ''));
        $email = trim((string)$request->post('email', ''));
        $username = trim((string)$request->post('username', ''));
        $password = (string)$request->post('password', '');
        $roleId = (int)$request->post('role_id', 0);
        $isActive = $request->post('is_active') ? 1 : 0;

        if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $roleId <= 0) {
            Session::flash('error', 'Valid full name, email, and role are required.');
            Response::redirect(url('/admin/administrators'));
        }

        try {
            if ($id) {
                if ($id === AuthService::id() && !$isActive) {
                    Session::flash('error', 'You cannot deactivate your own account.');
                    Response::redirect(url('/admin/administrators'));
                }
                AdminModel::update($id, [
                    'role_id' => $roleId,
                    'full_name' => $fullName,
                    'email' => $email,
                    'is_active' => $isActive,
                    'password' => $password,
                ]);
                ActivityLogger::log(AuthService::id(), 'admin_updated', 'administrator', $id, "Updated administrator #{$id}", [], $request->ip(), $request->userAgent());
                Session::flash('success', 'Administrator updated.');
            } else {
                if ($username === '' || strlen($password) < 8) {
                    Session::flash('error', 'Username and an 8+ character password are required for new administrators.');
                    Response::redirect(url('/admin/administrators'));
                }
                $newId = AdminModel::create([
                    'role_id' => $roleId,
                    'full_name' => $fullName,
                    'email' => $email,
                    'username' => $username,
                    'password' => $password,
                    'is_active' => $isActive,
                ]);
                ActivityLogger::log(AuthService::id(), 'admin_created', 'administrator', $newId, "Created administrator {$username}", [], $request->ip(), $request->userAgent());
                Session::flash('success', 'Administrator created.');
            }
        } catch (Throwable) {
            Session::flash('error', 'Could not save administrator (email or username may already exist).');
        }
        Response::redirect(url('/admin/administrators'));
    }

    public function settings(Request $request): void
    {
        Response::html(View::render('admin/settings', [
            'pageTitle' => 'Site settings — LightYearTech Library',
            'adminUser' => AuthService::user(),
            'settings' => SettingsService::allSafe(),
            'flashSuccess' => Session::flash('success'),
        ], 'layouts/admin'));
    }

    public function saveSettings(Request $request): void
    {
        $fields = [
            'site_name' => ['group' => 'branding'],
            'site_slogan' => ['group' => 'branding'],
            'site_tagline' => ['group' => 'branding'],
            'contact_email' => ['group' => 'contact'],
            'contact_phone' => ['group' => 'contact'],
            'contact_address' => ['group' => 'contact'],
            'announcement_banner' => ['group' => 'general'],
            'disclaimer_text' => ['group' => 'legal'],
            'library_purpose' => ['group' => 'content'],
            'empty_state_note' => ['group' => 'content'],
            'max_upload_mb' => ['group' => 'uploads'],
            'pdf_compress_above_mb' => ['group' => 'uploads'],
            'allowed_extensions' => ['group' => 'uploads'],
            'resources_per_page' => ['group' => 'general'],
        ];

        foreach ($fields as $key => $meta) {
            $val = trim((string)$request->post($key, ''));
            if ($key === 'max_upload_mb') {
                $val = (string)max(1, min(500, (int)$val));
            } elseif ($key === 'pdf_compress_above_mb') {
                $val = (string)max(1, min(500, (int)$val ?: 33));
            } elseif ($key === 'resources_per_page') {
                $val = (string)max(6, min(48, (int)$val));
            }
            SettingsService::set($key, $val, $meta['group']);
        }

        CacheService::flush();
        ActivityLogger::log(AuthService::id(), 'settings_updated', 'website_settings', null, 'Updated website branding and configuration settings.', [], $request->ip(), $request->userAgent());
        Session::flash('success', 'Website settings saved.');
        Response::redirect(url('/admin/settings'));
    }
}
