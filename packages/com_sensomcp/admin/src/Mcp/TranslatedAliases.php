<?php
/**
 * @copyright (C) 2026 Sensomedia. All rights reserved.
 * @license   GNU General Public License version 2 or later
 */

namespace Sensomedia\Component\Sensomcp\Administrator\Mcp;

use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Event\Event;

\defined('_JEXEC') or die;

/**
 * Alias d'articles traduits par une extension de traduction, stockés hors de #__content et
 * appliqués par ses propres règles du routeur du SITE — absentes dans l'application API où tourne MCP.
 *
 * Événement `onSensomcpResolveArticleAlias` (Joomla\Event\Event générique, aucune classe partagée) :
 *   entrée  : `articleIds` list<int> (vide = tous les articles) ;
 *   sortie  : chaque extension ajoute à `aliases` des lignes {article_id, language, alias}
 *             et son nom à `handledBy`.
 * Lecture seule : l'écouteur ne doit jamais générer d'alias.
 * Catégories : `onSensomcpResolveCategoryAlias`, même contrat (`categoryIds` → `aliases` {category_id, language, alias}).
 *
 * @since 1.8.0
 */
final class TranslatedAliases
{
    /**
     * @param  list<int> $articleIds vide = tous
     * @return array{handled: bool, by: list<string>, aliases: list<array{article_id:int, language:string, alias:string}>}
     *         `handled` = au moins une extension a répondu (même sans alias)
     */
    public static function collect(array $articleIds = []): array
    {
        $res = self::dispatch('onSensomcpResolveArticleAlias', 'articleIds', $articleIds);
        $out = [];

        foreach ($res['rows'] as $row) {
            if (!empty($row['article_id']) && isset($row['alias']) && (string) $row['alias'] !== '') {
                $out[] = ['article_id' => (int) $row['article_id'], 'language' => (string) ($row['language'] ?? ''), 'alias' => (string) $row['alias']];
            }
        }

        return ['handled' => $res['by'] !== [], 'by' => $res['by'], 'aliases' => $out];
    }

    /**
     * Alias de catégories (com_content) traduits. Événement `onSensomcpResolveCategoryAlias`, même contrat que
     * pour les articles : entrée `categoryIds` (vide = toutes), sortie `aliases` {category_id, language, alias}
     * + `handledBy`.
     *
     * @param  list<int> $categoryIds vide = toutes
     * @return array{handled: bool, by: list<string>, aliases: list<array{category_id:int, language:string, alias:string}>}
     */
    public static function collectCategories(array $categoryIds = []): array
    {
        $res = self::dispatch('onSensomcpResolveCategoryAlias', 'categoryIds', $categoryIds);
        $out = [];

        foreach ($res['rows'] as $row) {
            if (!empty($row['category_id']) && isset($row['alias']) && (string) $row['alias'] !== '') {
                $out[] = ['category_id' => (int) $row['category_id'], 'language' => (string) ($row['language'] ?? ''), 'alias' => (string) $row['alias']];
            }
        }

        return ['handled' => $res['by'] !== [], 'by' => $res['by'], 'aliases' => $out];
    }

    /**
     * @param  list<int> $ids
     * @return array{by: list<string>, rows: list<array<string,mixed>>}
     */
    private static function dispatch(string $name, string $idsArg, array $ids): array
    {
        $event = new Event($name, [
            $idsArg     => array_values(array_map('intval', $ids)),
            'aliases'   => [],
            'handledBy' => [],
        ]);

        try {
            $app = Factory::getApplication();
            PluginHelper::importPlugin('system', null, true, $app->getDispatcher());
            $app->getDispatcher()->dispatch($name, $event);
        } catch (\Throwable) {
            return ['by' => [], 'rows' => []];
        }

        $rows = array_values(array_filter((array) $event->getArgument('aliases', []), 'is_array'));
        $by   = array_values(array_filter(array_map('strval', (array) $event->getArgument('handledBy', []))));

        return ['by' => $by, 'rows' => $rows];
    }
}
