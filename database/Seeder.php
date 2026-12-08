<?php
declare(strict_types=1);

namespace Database;

use PDO;

/**
 * Idempotent database seeder for LightYearTech Library.
 * Seeds ONLY structural educational categories, roles, and settings.
 * Never fabricates educational papers or administrator passwords.
 */
final class Seeder
{
    public static function run(PDO $pdo): void
    {
        self::seedRoles($pdo);
        $boards = self::seedBoards($pdo);
        $levels = self::seedLevels($pdo, $boards);
        $subjects = self::seedSubjects($pdo);
        self::seedSubjectLevels($pdo, $boards, $levels, $subjects);
        self::seedResourceTypes($pdo);
        self::seedSettings($pdo);
    }

    private static function seedRoles(PDO $pdo): void
    {
        $roles = [
            [
                'name' => 'super_admin',
                'display_name' => 'Super Administrator',
                'permissions' => ['*'],
            ],
            [
                'name' => 'content_admin',
                'display_name' => 'Content Administrator',
                'permissions' => ['resources.manage', 'categories.manage', 'requests.manage', 'reports.manage', 'analytics.view'],
            ],
            [
                'name' => 'moderator',
                'display_name' => 'Library Moderator',
                'permissions' => ['resources.upload', 'resources.edit', 'requests.manage', 'reports.manage'],
            ],
        ];

        $check = $pdo->prepare('SELECT id FROM admin_roles WHERE name = ?');
        $insert = $pdo->prepare('INSERT INTO admin_roles (name, display_name, permissions_json) VALUES (?, ?, ?)');

        foreach ($roles as $role) {
            $check->execute([$role['name']]);
            if (!$check->fetchColumn()) {
                $insert->execute([
                    $role['name'],
                    $role['display_name'],
                    json_encode($role['permissions'], JSON_THROW_ON_ERROR),
                ]);
            }
        }
    }

    /**
     * @return array<string, int>
     */
    private static function seedBoards(PDO $pdo): array
    {
        $boards = [
            [
                'name' => 'Zimbabwe School Examinations Council',
                'short_name' => 'ZIMSEC',
                'slug' => 'zimsec',
                'description' => 'National examination board of Zimbabwe covering ECD, Primary (Grade 1–7), Ordinary Level (Form 1–4), and Advanced Level (Form 5–6).',
                'sort_order' => 1,
            ],
            [
                'name' => 'Cambridge Assessment International Education',
                'short_name' => 'Cambridge',
                'slug' => 'cambridge',
                'description' => 'International qualifications covering Cambridge Early Years, Primary, Lower Secondary, Checkpoint, IGCSE, O Level, AS Level, and A Level.',
                'sort_order' => 2,
            ],
        ];

        $ids = [];
        $check = $pdo->prepare('SELECT id FROM examination_boards WHERE slug = ?');
        $insert = $pdo->prepare('INSERT INTO examination_boards (name, short_name, slug, description, sort_order, is_active) VALUES (?, ?, ?, ?, ?, 1)');

        foreach ($boards as $board) {
            $check->execute([$board['slug']]);
            $id = $check->fetchColumn();
            if (!$id) {
                $insert->execute([$board['name'], $board['short_name'], $board['slug'], $board['description'], $board['sort_order']]);
                $id = (int)$pdo->lastInsertId();
            }
            $ids[$board['slug']] = (int)$id;
        }

        return $ids;
    }

    /**
     * @param array<string, int> $boards
     * @return array<string, int>
     */
    private static function seedLevels(PDO $pdo, array $boards): array
    {
        $levels = [
            // ZIMSEC
            ['board' => 'zimsec', 'name' => 'Early Childhood Development — ECD A and B', 'slug' => 'ecd-a-b', 'group' => 'Early Childhood', 'order' => 1],
            ['board' => 'zimsec', 'name' => 'Grade 1–7', 'slug' => 'grade-1-7', 'group' => 'Primary', 'order' => 2],
            ['board' => 'zimsec', 'name' => 'Form 1', 'slug' => 'form-1', 'group' => 'Junior Secondary', 'order' => 3],
            ['board' => 'zimsec', 'name' => 'Form 2', 'slug' => 'form-2', 'group' => 'Junior Secondary', 'order' => 4],
            ['board' => 'zimsec', 'name' => 'Form 3', 'slug' => 'form-3', 'group' => 'Ordinary Level', 'order' => 5],
            ['board' => 'zimsec', 'name' => 'Form 4 — Ordinary Level', 'slug' => 'form-4-o-level', 'group' => 'Ordinary Level', 'order' => 6],
            ['board' => 'zimsec', 'name' => 'Form 5 — Advanced Level', 'slug' => 'form-5-a-level', 'group' => 'Advanced Level', 'order' => 7],
            ['board' => 'zimsec', 'name' => 'Form 6 — Advanced Level', 'slug' => 'form-6-a-level', 'group' => 'Advanced Level', 'order' => 8],

            // Cambridge International
            ['board' => 'cambridge', 'name' => 'Cambridge Early Years', 'slug' => 'cambridge-early-years', 'group' => 'Early Years', 'order' => 1],
            ['board' => 'cambridge', 'name' => 'Cambridge Primary', 'slug' => 'cambridge-primary', 'group' => 'Primary', 'order' => 2],
            ['board' => 'cambridge', 'name' => 'Cambridge Lower Secondary', 'slug' => 'cambridge-lower-secondary', 'group' => 'Lower Secondary', 'order' => 3],
            ['board' => 'cambridge', 'name' => 'Cambridge Checkpoint', 'slug' => 'cambridge-checkpoint', 'group' => 'Checkpoint', 'order' => 4],
            ['board' => 'cambridge', 'name' => 'Cambridge IGCSE', 'slug' => 'cambridge-igcse', 'group' => 'Upper Secondary', 'order' => 5],
            ['board' => 'cambridge', 'name' => 'Cambridge O Level', 'slug' => 'cambridge-o-level', 'group' => 'Upper Secondary', 'order' => 6],
            ['board' => 'cambridge', 'name' => 'Cambridge International AS Level', 'slug' => 'cambridge-as-level', 'group' => 'Advanced', 'order' => 7],
            ['board' => 'cambridge', 'name' => 'Cambridge International A Level', 'slug' => 'cambridge-a-level', 'group' => 'Advanced', 'order' => 8],
        ];

        $ids = [];
        $check = $pdo->prepare('SELECT id FROM educational_levels WHERE board_id = ? AND slug = ?');
        $insert = $pdo->prepare('INSERT INTO educational_levels (board_id, name, slug, category_group, sort_order, is_active) VALUES (?, ?, ?, ?, ?, 1)');

        foreach ($levels as $level) {
            $boardId = $boards[$level['board']];
            $check->execute([$boardId, $level['slug']]);
            $id = $check->fetchColumn();
            if (!$id) {
                $insert->execute([$boardId, $level['name'], $level['slug'], $level['group'], $level['order']]);
                $id = (int)$pdo->lastInsertId();
            }
            $ids[$level['board'] . ':' . $level['slug']] = (int)$id;
        }

        return $ids;
    }

    /**
     * @return array<string, int>
     */
    private static function seedSubjects(PDO $pdo): array
    {
        $subjects = [
            ['Mathematics', 'mathematics', 'MATH', 'calculator'],
            ['Additional Mathematics', 'additional-mathematics', 'ADDMATH', 'sigma'],
            ['Pure Mathematics', 'pure-mathematics', 'PMATH', 'function-square'],
            ['Further Mathematics', 'further-mathematics', 'FMATH', 'compass'],
            ['English Language', 'english-language', 'ENG', 'book-open'],
            ['Literature in English', 'literature-in-english', 'LIT', 'feather'],
            ['Combined Science', 'combined-science', 'CSCI', 'flask-conical'],
            ['Biology', 'biology', 'BIO', 'dna'],
            ['Chemistry', 'chemistry', 'CHEM', 'atom'],
            ['Physics', 'physics', 'PHYS', 'zap'],
            ['Computer Science', 'computer-science', 'CS', 'cpu'],
            ['Information and Communication Technology', 'ict', 'ICT', 'monitor'],
            ['Geography', 'geography', 'GEO', 'globe'],
            ['History', 'history', 'HIST', 'landmark'],
            ['Heritage Studies', 'heritage-studies', 'HER', 'award'],
            ['Family and Religious Studies', 'family-and-religious-studies', 'FRS', 'heart'],
            ['Religious Studies', 'religious-studies', 'RS', 'book'],
            ['Sociology', 'sociology', 'SOC', 'users'],
            ['Business Studies', 'business-studies', 'BUS', 'briefcase'],
            ['Commerce', 'commerce', 'COMM', 'shopping-bag'],
            ['Economics', 'economics', 'ECON', 'trending-up'],
            ['Accounting', 'accounting', 'ACC', 'file-spreadsheet'],
            ['Agriculture', 'agriculture', 'AGRI', 'sprout'],
            ['Shona', 'shona', 'SHONA', 'languages'],
            ['Ndebele', 'ndebele', 'NDEB', 'languages'],
            ['French', 'french', 'FR', 'languages'],
            ['Design and Technology', 'design-and-technology', 'DT', 'wrench'],
            ['Food and Nutrition', 'food-and-nutrition', 'FN', 'utensils'],
            ['Technical Graphics', 'technical-graphics', 'TG', 'ruler'],
            ['Environmental Science', 'environmental-science', 'ENV', 'leaf'],
            ['Art and Design', 'art-and-design', 'ART', 'palette'],
        ];

        $ids = [];
        $check = $pdo->prepare('SELECT id FROM subjects WHERE slug = ?');
        $insert = $pdo->prepare('INSERT INTO subjects (name, slug, code, icon, is_active) VALUES (?, ?, ?, ?, 1)');

        foreach ($subjects as [$name, $slug, $code, $icon]) {
            $check->execute([$slug]);
            $id = $check->fetchColumn();
            if (!$id) {
                $insert->execute([$name, $slug, $code, $icon]);
                $id = (int)$pdo->lastInsertId();
            }
            $ids[$slug] = (int)$id;
        }

        return $ids;
    }

    /**
     * Associate default subjects with appropriate boards and levels.
     *
     * @param array<string, int> $boards
     * @param array<string, int> $levels
     * @param array<string, int> $subjects
     */
    private static function seedSubjectLevels(PDO $pdo, array $boards, array $levels, array $subjects): void
    {
        $zimsecCore = [
            'mathematics', 'english-language', 'combined-science', 'geography',
            'history', 'heritage-studies', 'family-and-religious-studies',
            'agriculture', 'shona', 'ndebele', 'commerce', 'accounting',
            'business-studies', 'computer-science', 'biology', 'chemistry', 'physics',
        ];
        $zimsecALevel = [
            'pure-mathematics', 'further-mathematics', 'mathematics', 'english-language',
            'literature-in-english', 'biology', 'chemistry', 'physics', 'computer-science',
            'geography', 'history', 'family-and-religious-studies', 'sociology',
            'business-studies', 'economics', 'accounting', 'agriculture', 'shona', 'ndebele',
        ];
        $cambridgeIGCSE = [
            'mathematics', 'additional-mathematics', 'english-language', 'literature-in-english',
            'combined-science', 'biology', 'chemistry', 'physics', 'computer-science', 'ict',
            'geography', 'history', 'religious-studies', 'sociology', 'business-studies',
            'economics', 'accounting', 'french', 'design-and-technology', 'food-and-nutrition',
            'environmental-science', 'art-and-design',
        ];
        $cambridgeALevel = [
            'mathematics', 'further-mathematics', 'english-language', 'literature-in-english',
            'biology', 'chemistry', 'physics', 'computer-science', 'ict', 'geography',
            'history', 'sociology', 'business-studies', 'economics', 'accounting',
            'design-and-technology', 'art-and-design',
        ];

        $mappings = [
            'zimsec:grade-1-7' => ['mathematics', 'english-language', 'heritage-studies', 'agriculture', 'shona', 'ndebele', 'environmental-science'],
            'zimsec:form-1' => $zimsecCore,
            'zimsec:form-2' => $zimsecCore,
            'zimsec:form-3' => array_merge($zimsecCore, ['additional-mathematics', 'literature-in-english', 'economics', 'food-and-nutrition', 'technical-graphics', 'design-and-technology', 'art-and-design', 'french']),
            'zimsec:form-4-o-level' => array_merge($zimsecCore, ['additional-mathematics', 'literature-in-english', 'economics', 'food-and-nutrition', 'technical-graphics', 'design-and-technology', 'art-and-design', 'french']),
            'zimsec:form-5-a-level' => $zimsecALevel,
            'zimsec:form-6-a-level' => $zimsecALevel,
            'cambridge:cambridge-primary' => ['mathematics', 'english-language', 'combined-science', 'ict'],
            'cambridge:cambridge-lower-secondary' => ['mathematics', 'english-language', 'combined-science', 'ict', 'geography', 'history'],
            'cambridge:cambridge-checkpoint' => ['mathematics', 'english-language', 'combined-science'],
            'cambridge:cambridge-igcse' => $cambridgeIGCSE,
            'cambridge:cambridge-o-level' => $cambridgeIGCSE,
            'cambridge:cambridge-as-level' => $cambridgeALevel,
            'cambridge:cambridge-a-level' => $cambridgeALevel,
        ];

        $check = $pdo->prepare('SELECT id FROM subject_levels WHERE subject_id = ? AND level_id = ?');
        $insert = $pdo->prepare('INSERT INTO subject_levels (subject_id, level_id, board_id) VALUES (?, ?, ?)');

        foreach ($mappings as $levelKey => $subjectSlugs) {
            if (!isset($levels[$levelKey])) {
                continue;
            }
            [$boardSlug] = explode(':', $levelKey, 2);
            $boardId = $boards[$boardSlug];
            $levelId = $levels[$levelKey];

            foreach ($subjectSlugs as $subjectSlug) {
                if (!isset($subjects[$subjectSlug])) {
                    continue;
                }
                $subjectId = $subjects[$subjectSlug];
                $check->execute([$subjectId, $levelId]);
                if (!$check->fetchColumn()) {
                    $insert->execute([$subjectId, $levelId, $boardId]);
                }
            }
        }
    }

    private static function seedResourceTypes(PDO $pdo): void
    {
        $types = [
            ['Past Papers', 'past-papers', 'Official and authorized past examination question papers', 'file-text', 1],
            ['Marking Schemes', 'marking-schemes', 'Official answer guides and marking rubrics', 'check-square', 2],
            ['Examiner Reports', 'examiner-reports', 'Principal examiner feedback and candidate performance reports', 'clipboard-list', 3],
            ['Revision Notes', 'revision-notes', 'Concise topic summaries and study notes', 'book-open', 4],
            ['Textbooks', 'textbooks', 'Comprehensive open-licensed or authorized course textbooks', 'book', 5],
            ['Study Guides', 'study-guides', 'Structured exam preparation and concept guides', 'compass', 6],
            ['Syllabuses', 'syllabuses', 'Curriculum syllabus outlines and assessment objectives', 'list-checks', 7],
            ['Specimen Papers', 'specimen-papers', 'Sample examination papers for new syllabuses', 'file-plus', 8],
            ['Worksheets', 'worksheets', 'Printable classroom and homework exercises', 'file-spreadsheet', 9],
            ['Practice Questions', 'practice-questions', 'Topical practice sets and worked problems', 'help-circle', 10],
            ['Answer Booklets', 'answer-booklets', 'Worked solutions and structured answer booklets', 'file-check', 11],
            ['Teacher Guides', 'teacher-guides', 'Instructional handbooks and schemes of work', 'graduation-cap', 12],
            ['Lesson Plans', 'lesson-plans', 'Structured classroom teaching plans', 'calendar', 13],
            ['Practical Materials', 'practical-materials', 'Laboratory instructions and practical exam prep', 'flask-conical', 14],
            ['Presentations', 'presentations', 'Slide decks for classroom and self-study use', 'monitor', 15],
            ['Audio', 'audio-resources', 'Language listening tracks and spoken revision', 'headphones', 16],
            ['Videos', 'video-resources', 'Recorded lessons and visual demonstrations', 'video', 17],
            ['Project Guides', 'project-guides', 'Coursework, CALA, and research project guides', 'folder', 18],
            ['Curriculum Documents', 'curriculum-documents', 'National and international framework documents', 'landmark', 19],
        ];

        $check = $pdo->prepare('SELECT id FROM resource_types WHERE slug = ?');
        $insert = $pdo->prepare('INSERT INTO resource_types (name, slug, description, icon, sort_order, is_active) VALUES (?, ?, ?, ?, ?, 1)');

        foreach ($types as [$name, $slug, $desc, $icon, $order]) {
            $check->execute([$slug]);
            if (!$check->fetchColumn()) {
                $insert->execute([$name, $slug, $desc, $icon, $order]);
            }
        }
    }

    private static function seedSettings(PDO $pdo): void
    {
        $settings = [
            ['site_name', 'LightYearTech Library', 'branding'],
            ['site_slogan', 'Knowledge Without Boundaries', 'branding'],
            ['site_tagline', 'Your Gateway to Academic Excellence.', 'branding'],
            ['contact_email', 'library@lightyeartech.co.zw', 'contact'],
            ['contact_phone', '+263 77 000 0000', 'contact'],
            ['contact_address', 'Harare, Zimbabwe', 'contact'],
            ['announcement_banner', '', 'general'],
            ['disclaimer_text', 'LightYearTech Library is an independent educational resource platform and is not officially affiliated with, endorsed by, or connected to ZIMSEC or Cambridge Assessment International Education.', 'legal'],
            ['max_upload_mb', '50', 'uploads'],
            ['allowed_extensions', 'pdf,doc,docx,ppt,pptx,xls,xlsx,txt,png,jpg,jpeg,mp3,mp4', 'uploads'],
            ['resources_per_page', '12', 'general'],
        ];

        $check = $pdo->prepare('SELECT id FROM website_settings WHERE setting_key = ?');
        $insert = $pdo->prepare('INSERT INTO website_settings (setting_key, setting_value, setting_group) VALUES (?, ?, ?)');

        foreach ($settings as [$key, $val, $group]) {
            $check->execute([$key]);
            if (!$check->fetchColumn()) {
                $insert->execute([$key, $val, $group]);
            }
        }
    }
}
