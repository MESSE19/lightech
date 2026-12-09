<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;
use Throwable;

final class SettingsService
{
    /** @var array<string, string>|null */
    private static ?array $cache = null;

    public static function clearCache(): void
    {
        self::$cache = null;
    }

    /**
     * @return array<string, string>
     */
    public static function allSafe(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $defaults = [
            'site_name' => 'LightYearTech Library',
            'site_slogan' => 'Knowledge Without Boundaries',
            'site_tagline' => 'Your Gateway to Academic Excellence.',
            'contact_email' => 'library@lightyeartech.co.zw',
            'contact_phone' => '+263 77 000 0000',
            'contact_address' => 'Harare, Zimbabwe',
            'announcement_banner' => '',
            'disclaimer_text' => 'LightYearTech Library is an independent educational resource platform and is not officially affiliated with ZIMSEC or Cambridge Assessment International Education.',
            'max_upload_mb' => '50',
            'allowed_extensions' => 'pdf,doc,docx,ppt,pptx,xls,xlsx,txt,png,jpg,jpeg,mp3,mp4',
            'resources_per_page' => '12',
            'library_purpose' => 'A free library of past papers, marking schemes, syllabuses and teaching resources for ZIMSEC and Cambridge learners and teachers, with every document labelled by who made it and how far it has been reviewed.',
            'empty_state_note' => 'The first collections are being reviewed before they are published. Documents appear here once their author, curriculum alignment and review status have been checked.',
        ];
        try {
            $pdo = Database::pdo();
            $stmt = $pdo->query('SELECT setting_key, setting_value FROM website_settings');
            $rows = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            if (is_array($rows)) {
                foreach ($rows as $k => $v) {
                    $defaults[$k] = (string)$v;
                }
            }
            self::$cache = $defaults;
        } catch (Throwable) {
            return $defaults;
        }
        return self::$cache;
    }

    public static function get(string $key, string $default = ''): string
    {
        $all = self::allSafe();
        return $all[$key] ?? $default;
    }

    public static function set(string $key, string $value, string $group = 'general'): void
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT id FROM website_settings WHERE setting_key = ?');
        $stmt->execute([$key]);
        if ($stmt->fetchColumn()) {
            $upd = $pdo->prepare('UPDATE website_settings SET setting_value = ?, updated_at = ? WHERE setting_key = ?');
            $upd->execute([$value, date('Y-m-d H:i:s'), $key]);
        } else {
            $ins = $pdo->prepare('INSERT INTO website_settings (setting_key, setting_value, setting_group, updated_at) VALUES (?, ?, ?, ?)');
            $ins->execute([$key, $value, $group, date('Y-m-d H:i:s')]);
        }
        self::clearCache();
    }
}
