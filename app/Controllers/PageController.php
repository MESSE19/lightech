<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\CategoryModel;
use App\Models\ReportModel;
use App\Models\RequestModel;
use App\Models\ResourceModel;
use App\Services\FormGuard;

final class PageController
{
    public function requestForm(Request $request): void
    {
        Response::html(View::render('public/request_resource', [
            'pageTitle' => 'Request a resource — LightYearTech Library',
            'metaDescription' => 'Cannot find a specific ZIMSEC or Cambridge past paper or textbook? Request it from the LightYearTech Library team.',
            'boards' => CategoryModel::boards(true),
            'levels' => CategoryModel::levels(null, true),
            'resourceTypes' => CategoryModel::resourceTypes(true),
            'flashSuccess' => Session::flash('success'),
            'flashError' => Session::flash('error'),
            'breadcrumbs' => [['label' => 'Home', 'url' => url('/')], ['label' => 'Request a resource', 'url' => null]],
        ]));
    }

    public function submitRequest(Request $request): void
    {
        $name = trim((string)$request->post('requester_name', ''));
        $email = trim((string)$request->post('requester_email', ''));
        $subjectName = trim((string)$request->post('subject_name', ''));
        $title = trim((string)$request->post('title_or_topic', ''));

        if ($name === '' || $subjectName === '' || $title === '') {
            Session::flash('error', 'Add your name, the subject and what you’re looking for.');
            Response::redirect(url('/request-resource'));
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Session::flash('error', 'That email address doesn’t look right. Correct it or leave it blank.');
            Response::redirect(url('/request-resource'));
        }

        FormGuard::check($request, 'request');
        RequestModel::create([
            'requester_name' => mb_substr($name, 0, 120),
            'requester_email' => $email,
            'board_id' => $request->post('board_id'),
            'level_id' => $request->post('level_id'),
            'subject_name' => mb_substr($subjectName, 0, 120),
            'resource_type_id' => $request->post('resource_type_id'),
            'exam_year' => $request->post('exam_year'),
            'title_or_topic' => mb_substr($title, 0, 200),
            'details' => mb_substr(trim((string)$request->post('details', '')), 0, 5000),
        ], $request->ip());

        Session::flash('success', 'Thanks, your request has been received. We’ll add the document if we can source an authorised copy.');
        Response::redirect(url('/request-resource'));
    }

    public function about(Request $request): void
    {
        Response::html(View::render('public/about', [
            'pageTitle' => 'About — LightYearTech Library',
            'metaDescription' => 'Learn about LightYearTech Library, our mission of Knowledge Without Boundaries, and our support for ZIMSEC and Cambridge learners.',
            'stats' => ResourceModel::publicStats(),
            'breadcrumbs' => [['label' => 'Home', 'url' => url('/')], ['label' => 'About', 'url' => null]],
        ]));
    }

    public function standards(Request $request): void
    {
        Response::html(View::render('public/standards', [
            'pageTitle' => 'How we review documents — LightYearTech Library',
            'metaDescription' => 'How documents in LightYearTech Library are classified, reviewed, versioned and approved before teachers and learners rely on them.',
            'canonicalUrl' => url('/how-we-review'),
            'breadcrumbs' => [['label' => 'Home', 'url' => url('/')], ['label' => 'How we review', 'url' => null]],
        ]));
    }

    public function contact(Request $request): void
    {
        Response::html(View::render('public/contact', [
            'pageTitle' => 'Contact — LightYearTech Library',
            'metaDescription' => 'Get in touch with the LightYearTech Library team for partnerships, feedback, or support.',
            'breadcrumbs' => [['label' => 'Home', 'url' => url('/')], ['label' => 'Contact', 'url' => null]],
        ]));
    }

    public function privacy(Request $request): void
    {
        Response::html(View::render('public/legal', [
            'pageTitle' => 'Privacy Policy — LightYearTech Library',
            'heading' => 'Privacy policy',
            'docType' => 'privacy',
            'breadcrumbs' => [['label' => 'Home', 'url' => url('/')], ['label' => 'Privacy', 'url' => null]],
        ]));
    }

    public function terms(Request $request): void
    {
        Response::html(View::render('public/legal', [
            'pageTitle' => 'Terms of use — LightYearTech Library',
            'heading' => 'Terms of use',
            'docType' => 'terms',
            'breadcrumbs' => [['label' => 'Home', 'url' => url('/')], ['label' => 'Terms of use', 'url' => null]],
        ]));
    }

    public function copyright(Request $request): void
    {
        Response::html(View::render('public/legal', [
            'pageTitle' => 'Copyright Policy — LightYearTech Library',
            'heading' => 'Copyright policy',
            'docType' => 'copyright',
            'breadcrumbs' => [['label' => 'Home', 'url' => url('/')], ['label' => 'Copyright', 'url' => null]],
        ]));
    }

    public function takedownForm(Request $request): void
    {
        $resources = ResourceModel::search(['per_page' => 50, 'sort' => 'title'], true)['items'];
        Response::html(View::render('public/takedown', [
            'pageTitle' => 'Takedown request — LightYearTech Library',
            'resources' => $resources,
            'flashSuccess' => Session::flash('success'),
            'flashError' => Session::flash('error'),
            'breadcrumbs' => [['label' => 'Home', 'url' => url('/')], ['label' => 'Takedown request', 'url' => null]],
        ]));
    }

    public function submitTakedown(Request $request): void
    {
        $name = trim((string)$request->post('reporter_name', ''));
        $email = trim((string)$request->post('reporter_email', ''));
        $resourceUrl = trim((string)$request->post('resource_url', ''));
        $details = trim((string)$request->post('details', ''));

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($details) < 10) {
            Session::flash('error', 'Add your name, a valid email address and the basis of your claim.');
            Response::redirect(url('/takedown-request'));
        }

        FormGuard::check($request, 'takedown');
        $name = mb_substr($name, 0, 120);
        $details = mb_substr($details, 0, 5000);
        $resourceUrl = mb_substr($resourceUrl, 0, 200);
        $resourceId = (int)$request->post('resource_id', 0);
        $resourceId = $resourceId > 0 && ResourceModel::findById($resourceId) ? $resourceId : 0;
        if ($resourceId <= 0 && preg_match('#/resource/([a-z0-9-]+)#i', $resourceUrl, $m)) {
            $found = ResourceModel::findBySlug($m[1], false);
            $resourceId = $found ? (int)$found['id'] : 0;
        }

        if ($resourceId > 0) {
            ReportModel::create($resourceId, [
                'reporter_name' => $name,
                'reporter_email' => $email,
                'reason' => 'copyright_issue',
                'details' => "COPYRIGHT TAKEDOWN NOTICE\nURL: {$resourceUrl}\n\n{$details}",
            ], $request->ip());
        } else {
            RequestModel::create([
                'requester_name' => $name,
                'requester_email' => $email,
                'subject_name' => 'COPYRIGHT TAKEDOWN',
                'title_or_topic' => $resourceUrl ?: 'Copyright Takedown Notice',
                'details' => $details,
            ], $request->ip());
        }

        Session::flash('success', 'Your notice has been received. We’ll review it and reply by email.');
        Response::redirect(url('/takedown-request'));
    }

    public function offline(Request $request): void
    {
        Response::html(View::render('public/offline', [
            'pageTitle' => 'Offline — LightYearTech Library',
        ]));
    }

    public function robotsTxt(Request $request): void
    {
        $host = preg_replace('/[^a-zA-Z0-9.\-:]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost';
        $sitemapUrl = ($request->isHttps() ? 'https' : 'http') . '://' . $host . url('/sitemap.xml');
        $lines = [
            'User-agent: *',
            'Disallow: /admin',
            'Disallow: /admin/',
            'Disallow: /install',
            'Disallow: /api/',
            'Allow: /',
            '',
            'Sitemap: ' . $sitemapUrl,
        ];
        Response::text(implode("\n", $lines));
    }

    public function sitemapXml(Request $request): void
    {
        $scheme = $request->isHttps() ? 'https' : 'http';
        $cleanHost = preg_replace('/[^a-zA-Z0-9.\-:]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost';
        $host = $scheme . '://' . $cleanHost;
        $urls = [
            ['loc' => $host . url('/'), 'priority' => '1.0'],
            ['loc' => $host . url('/library'), 'priority' => '0.9'],
            ['loc' => $host . url('/zimsec'), 'priority' => '0.9'],
            ['loc' => $host . url('/cambridge'), 'priority' => '0.9'],
            ['loc' => $host . url('/subjects'), 'priority' => '0.8'],
            ['loc' => $host . url('/past-papers'), 'priority' => '0.8'],
            ['loc' => $host . url('/textbooks'), 'priority' => '0.8'],
            ['loc' => $host . url('/request-resource'), 'priority' => '0.6'],
            ['loc' => $host . url('/about'), 'priority' => '0.5'],
            ['loc' => $host . url('/contact'), 'priority' => '0.5'],
        ];

        foreach (CategoryModel::boards(true) as $b) {
            $urls[] = ['loc' => $host . url('/board/' . $b['slug']), 'priority' => '0.8'];
        }
        foreach (CategoryModel::levels(null, true) as $l) {
            $urls[] = ['loc' => $host . url('/board/' . $l['board_slug'] . '/' . $l['slug']), 'priority' => '0.7'];
        }
        foreach (CategoryModel::subjects(true) as $s) {
            $urls[] = ['loc' => $host . url('/subject/' . $s['slug']), 'priority' => '0.7'];
        }
        foreach (ResourceModel::allForSitemap() as $r) {
            $urls[] = [
                'loc' => $host . url('/resource/' . $r['slug']),
                'lastmod' => date('Y-m-d', strtotime((string)$r['updated_at'])),
                'priority' => '0.8',
            ];
        }

        $xml = ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'];
        foreach ($urls as $u) {
            $xml[] = '<url>';
            $xml[] = '<loc>' . htmlspecialchars($u['loc'], ENT_XML1, 'UTF-8') . '</loc>';
            if (!empty($u['lastmod'])) {
                $xml[] = '<lastmod>' . $u['lastmod'] . '</lastmod>';
            }
            $xml[] = '<priority>' . $u['priority'] . '</priority>';
            $xml[] = '</url>';
        }
        $xml[] = '</urlset>';

        Response::xml(implode("\n", $xml));
    }
}
