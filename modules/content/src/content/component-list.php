<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Component List
 *
 * The site components (site/components/*.php) with their file metadata and
 * the templates that call each one.
 *
 * PILLAR-07 wave 3 moved this out of api/components/index.php. The endpoint
 * keeps the URL, the gate and the response envelope (including the ETag
 * handling, which is a transport concern); scanning the template tree for
 * `component('name' …` is content-domain work.
 */
class ComponentList
{
    /**
     * Every component file, sorted by path, each with the templates using it.
     *
     * @return list<array{name:string,file:string,size:int,lastModified:int,usedBy:list<string>}>
     */
    public static function all(): array
    {
        $components = [];
        $files = glob(SITE_COMPONENTS_DIR . '/*.php') ?: [];
        sort($files);

        foreach ($files as $file) {
            $name = basename($file, '.php');
            $components[] = [
                'name' => $name,
                'file' => 'site/components/' . $name . '.php',
                'size' => (int) filesize($file),
                'lastModified' => (int) filemtime($file),
            ];
        }

        $templateFiles = is_dir(SITE_TEMPLATES_DIR) ? (glob(SITE_TEMPLATES_DIR . '/*.php') ?: []) : [];
        sort($templateFiles);

        foreach ($components as &$component) {
            $component['usedBy'] = self::usedBy($component['name'], $templateFiles);
        }
        unset($component);

        return $components;
    }

    /**
     * Which templates call component('name' … — by template basename.
     *
     * @param list<string> $templateFiles
     * @return list<string>
     */
    private static function usedBy(string $name, array $templateFiles): array
    {
        $usedBy = [];
        $pattern = '/\bcomponent\s*\(\s*[\'"]' . preg_quote($name, '/') . '[\'"]/';

        foreach ($templateFiles as $templateFile) {
            $content = file_get_contents($templateFile);
            if ($content !== false && preg_match($pattern, $content)) {
                $usedBy[] = basename($templateFile, '.php');
            }
        }

        return $usedBy;
    }
}