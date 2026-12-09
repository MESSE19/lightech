<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Models\AdminModel;
use App\Models\CategoryModel;
use App\Models\ResourceModel;
use App\Services\CacheService;

final class HomeController
{
    public function index(Request $request): void
    {
        if (!Database::isSchemaReady() || AdminModel::countAll() === 0) {
            Response::redirect(url('/install'));
        }

        $data = CacheService::remember('homepage_data_v2', 60, static function (): array {
            return [
                'stats' => ResourceModel::publicStats(),
                'boards' => CategoryModel::boards(true),
                'levels' => CategoryModel::levels(null, true),
                'subjects' => CategoryModel::subjects(true),
                'resourceTypes' => CategoryModel::resourceTypes(true),
                'recentResources' => ResourceModel::recent(6),
                'popularResources' => ResourceModel::mostDownloaded(6),
                'popularPapers' => ResourceModel::popularPastPapers(6),
                'collections' => \App\Models\CollectionModel::all(true),
            ];
        });

        Response::html(View::render('public/home', array_merge($data, [
            'pageTitle' => 'LightYearTech Library — ZIMSEC and Cambridge past papers and textbooks',
            'metaDescription' => 'Free ZIMSEC and Cambridge past papers, marking schemes, syllabuses and textbooks. Preview any document before you download it.',
            'canonicalUrl' => url('/'),
        ])));
    }
}
