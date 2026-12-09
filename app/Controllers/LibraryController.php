<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Models\CategoryModel;
use App\Models\ResourceModel;
use App\Services\SettingsService;

final class LibraryController
{
    public function browse(Request $request, array $presetFilters = []): void
    {
        $perPage = (int)SettingsService::get('resources_per_page', '12');
        $filters = [
            'q' => trim((string)$request->query('q', '')),
            'board' => $presetFilters['board'] ?? (string)$request->query('board', ''),
            'level' => $presetFilters['level'] ?? (string)$request->query('level', ''),
            'subject' => $presetFilters['subject'] ?? (string)$request->query('subject', ''),
            'type' => $presetFilters['type'] ?? (string)$request->query('type', ''),
            'year' => (string)$request->query('year', ''),
            'session' => (string)$request->query('session', ''),
            'paper' => (string)$request->query('paper', ''),
            'language' => (string)$request->query('language', ''),
            'format' => (string)$request->query('format', ''),
            'audience' => (string)$request->query('audience', ''),
            'review' => (string)$request->query('review', ''),
            'collection' => $presetFilters['collection'] ?? (string)$request->query('collection', ''),
            'sort' => (string)$request->query('sort', $request->query('q') ? 'relevance' : 'recent'),
            'page' => max(1, (int)$request->query('page', 1)),
            'per_page' => $perPage,
        ];

        $results = ResourceModel::search($filters, true);
        $boards = CategoryModel::boards(true);
        $selectedBoard = null;
        if ($filters['board'] !== '') {
            $selectedBoard = is_numeric($filters['board'])
                ? CategoryModel::findBoardById((int)$filters['board'])
                : CategoryModel::findBoardBySlug((string)$filters['board']);
        }

        $levels = CategoryModel::levels($selectedBoard ? (int)$selectedBoard['id'] : null, true);
        $subjects = CategoryModel::subjects(true);
        $resourceTypes = CategoryModel::resourceTypes(true);
        $facets = ResourceModel::distinctFilterValues();

        $title = $presetFilters['page_title'] ?? 'Library';
        if ($filters['q'] !== '') {
            $title = 'Results for “' . $filters['q'] . '”';
        }

        Response::html(View::render('public/library', [
            'pageTitle' => $title . ' — LightYearTech Library',
            'heading' => $presetFilters['heading'] ?? ($filters['q'] !== '' ? 'Results for “' . $filters['q'] . '”' : 'Library'),
            'subheading' => $presetFilters['subheading'] ?? 'Every published ZIMSEC and Cambridge document. Narrow it down by board, level, subject or year.',
            'metaDescription' => $presetFilters['meta_description'] ?? 'Browse free ZIMSEC and Cambridge past papers, marking schemes, textbooks, and study guides.',
            'breadcrumbs' => $presetFilters['breadcrumbs'] ?? [['label' => 'Home', 'url' => url('/')], ['label' => 'Library', 'url' => null]],
            'filters' => $filters,
            'results' => $results,
            'boards' => $boards,
            'levels' => $levels,
            'subjects' => $subjects,
            'resourceTypes' => $resourceTypes,
            'facets' => $facets,
            'collections' => \App\Models\CollectionModel::all(true),
            'collectionMeta' => $presetFilters['collection_meta'] ?? null,
            'libraryTotal' => (int)(ResourceModel::publicStats()['resources'] ?? 0),
        ]));
    }

    public function zimsec(Request $request): void
    {
        $board = CategoryModel::findBoardBySlug('zimsec');
        $this->browse($request, [
            'board' => 'zimsec',
            'page_title' => 'ZIMSEC',
            'heading' => $board['name'] ?? 'ZIMSEC',
            'subheading' => $board['description'] ?? 'Resources for ZIMSEC ECD, Grade 1–7, Form 1–4 Ordinary Level, and Form 5–6 Advanced Level.',
            'breadcrumbs' => [['label' => 'Home', 'url' => url('/')], ['label' => 'ZIMSEC', 'url' => null]],
        ]);
    }

    public function cambridge(Request $request): void
    {
        $board = CategoryModel::findBoardBySlug('cambridge');
        $this->browse($request, [
            'board' => 'cambridge',
            'page_title' => 'Cambridge',
            'heading' => $board['name'] ?? 'Cambridge International',
            'subheading' => $board['description'] ?? 'Resources for Cambridge Primary, Checkpoint, IGCSE, O Level, AS Level, and A Level.',
            'breadcrumbs' => [['label' => 'Home', 'url' => url('/')], ['label' => 'Cambridge', 'url' => null]],
        ]);
    }

    public function pastPapers(Request $request): void
    {
        $this->browse($request, [
            'type' => 'past-papers',
            'page_title' => 'Past papers',
            'heading' => 'Past papers',
            'subheading' => 'ZIMSEC and Cambridge question papers. Marking schemes are linked on each paper where available.',
            'breadcrumbs' => [['label' => 'Home', 'url' => url('/')], ['label' => 'Past papers', 'url' => null]],
        ]);
    }

    public function textbooks(Request $request): void
    {
        $this->browse($request, [
            'type' => 'textbooks',
            'page_title' => 'Textbooks',
            'heading' => 'Textbooks',
            'subheading' => 'Open-licensed and authorised textbooks and coursebooks for primary and secondary subjects.',
            'breadcrumbs' => [['label' => 'Home', 'url' => url('/')], ['label' => 'Textbooks', 'url' => null]],
        ]);
    }

    public function subjectsDirectory(Request $request): void
    {
        $subjects = CategoryModel::subjects(true);
        $boards = CategoryModel::boards(true);
        $levels = CategoryModel::levels(null, true);

        Response::html(View::render('public/subjects', [
            'pageTitle' => 'Subjects and levels — LightYearTech Library',
            'metaDescription' => 'Explore all ZIMSEC and Cambridge subjects and educational levels available on LightYearTech Library.',
            'subjects' => $subjects,
            'boards' => $boards,
            'levels' => $levels,
            'breadcrumbs' => [['label' => 'Home', 'url' => url('/')], ['label' => 'Subjects', 'url' => null]],
        ]));
    }

    public function boardLanding(Request $request, array $params): void
    {
        $board = CategoryModel::findBoardBySlug($params['slug'] ?? '');
        if (!$board) {
            Response::html(View::render('errors/404', ['pageTitle' => 'Board Not Found']), 404);
        }
        $this->browse($request, [
            'board' => $board['slug'],
            'page_title' => $board['short_name'] . '',
            'heading' => $board['name'],
            'subheading' => (string)$board['description'],
            'breadcrumbs' => [
                ['label' => 'Home', 'url' => url('/')],
                ['label' => $board['short_name'], 'url' => null],
            ],
        ]);
    }

    public function levelLanding(Request $request, array $params): void
    {
        $board = CategoryModel::findBoardBySlug($params['boardSlug'] ?? '');
        $level = $board ? CategoryModel::findLevelBySlug((int)$board['id'], $params['levelSlug'] ?? '') : null;
        if (!$board || !$level) {
            Response::html(View::render('errors/404', ['pageTitle' => 'Educational Level Not Found']), 404);
        }
        $this->browse($request, [
            'board' => $board['slug'],
            'level' => $level['slug'],
            'page_title' => $board['short_name'] . ' ' . $level['name'],
            'heading' => $board['short_name'] . ' ' . $level['name'],
            'subheading' => $level['description'] ?: 'Documents for ' . $board['short_name'] . ' ' . $level['name'] . '.',
            'breadcrumbs' => [
                ['label' => 'Home', 'url' => url('/')],
                ['label' => $board['short_name'], 'url' => url('/board/' . $board['slug'])],
                ['label' => $level['name'], 'url' => null],
            ],
        ]);
    }

    public function subjectLanding(Request $request, array $params): void
    {
        $subject = CategoryModel::findSubjectBySlug($params['slug'] ?? '');
        if (!$subject) {
            Response::html(View::render('errors/404', ['pageTitle' => 'Subject Not Found']), 404);
        }
        $this->browse($request, [
            'subject' => $subject['slug'],
            'page_title' => $subject['name'],
            'heading' => $subject['name'],
            'subheading' => $subject['description'] ?: 'Past papers, syllabuses, notes and textbooks for ' . $subject['name'] . '.',
            'breadcrumbs' => [
                ['label' => 'Home', 'url' => url('/')],
                ['label' => 'Subjects', 'url' => url('/subjects')],
                ['label' => $subject['name'], 'url' => null],
            ],
        ]);
    }

    public function searchSuggest(Request $request): void
    {
        $q = trim((string)$request->query('q', ''));
        $items = ResourceModel::suggest($q, 8);
        Response::json(['suggestions' => $items]);
    }

    public function apiLevels(Request $request): void
    {
        $boardId = $request->query('board_id');
        $levels = CategoryModel::levels($boardId ? (int)$boardId : null, true);
        Response::json(['levels' => $levels]);
    }
}
