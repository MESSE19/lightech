<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Models\CollectionModel;

final class CollectionController
{
    public function index(Request $request): void
    {
        Response::html(View::render('public/collections', [
            'pageTitle' => 'Collections — LightYearTech Library',
            'metaDescription' => 'Curated, reviewed collections of exam and teaching resources, each with a named person responsible.',
            'canonicalUrl' => url('/collections'),
            'collections' => CollectionModel::all(true),
            'breadcrumbs' => [['label' => 'Home', 'url' => url('/')], ['label' => 'Collections', 'url' => null]],
        ]));
    }

    public function show(Request $request, array $params): void
    {
        $collection = CollectionModel::findBySlug((string)($params['slug'] ?? ''));
        if (!$collection) {
            Response::html(View::render('errors/404', ['pageTitle' => 'Collection not found']), 404);
        }
        (new LibraryController())->browse($request, [
            'collection' => $collection['slug'],
            'collection_meta' => $collection,
            'page_title' => $collection['name'],
            'heading' => $collection['name'],
            'subheading' => (string)($collection['summary'] ?? ''),
            'meta_description' => mb_substr((string)($collection['summary'] ?: $collection['name']), 0, 160),
            'breadcrumbs' => [
                ['label' => 'Home', 'url' => url('/')],
                ['label' => 'Collections', 'url' => url('/collections')],
                ['label' => $collection['name'], 'url' => null],
            ],
        ]);
    }
}
