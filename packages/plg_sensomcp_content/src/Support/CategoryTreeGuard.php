<?php
/**
 * @copyright (C) 2026 Sensomedia. All rights reserved.
 * @license   GNU General Public License version 2 or later
 */

namespace Sensomedia\Plugin\Sensomcp\Content\Support;

use Joomla\CMS\Log\Log;
use Joomla\CMS\Table\Category as CategoryTable;
use Joomla\Database\DatabaseInterface;
use Sensomedia\Component\Sensomcp\Administrator\Mcp\McpToolException;

\defined('_JEXEC') or die;

/**
 * Protège l'arbre des catégories (nested set lft/rgt de #__categories, commun à toutes
 * les extensions) pendant les écritures MCP.
 *
 * Pourquoi : le « verrou » de `Joomla\CMS\Table\Nested` n'est qu'un drapeau en mémoire,
 * propre à la requête. `CategoryModel::save()` termine par `$table->rebuild($id, $table->lft…)`
 * avec les bornes lues AVANT les plugins `onContentAfterSave` (Recherche avancée, traduction…),
 * qui peuvent durer plusieurs minutes. Un autre déplacement pendant ce temps (cas réel :
 * update_category 4 min + reorder_category envoyé entre-temps) fait réécrire des bornes
 * périmées → deux catégories aux mêmes lft/rgt + un trou.
 *
 * - `run()` sérialise les écritures MCP de l'arbre par un verrou de base (`GET_LOCK`,
 *   MySQL/MariaDB) ; si un déplacement est encore en cours, on attend LOCK_WAIT s puis on refuse.
 * - Avant et après l'opération, l'arbre est contrôlé ; incohérent → `rebuild()` du cœur
 *   (recalcule lft/rgt/level depuis parent_id, ordre lft) et le résultat le signale.
 *
 * Exception SQL assumée : contrôle d'intégrité en lecture (aucune API du cœur ne le fait).
 */
final class CategoryTreeGuard
{
    private const LOCK_WAIT = 10;

    private bool $rebuilt = false;

    public function __construct(private DatabaseInterface $db)
    {
    }

    /**
     * Exécute `$fn` sous verrou, arbre contrôlé (et reconstruit si besoin) avant et après.
     *
     * @template T
     * @param  callable(): T $fn
     * @return T
     */
    public function run(callable $fn): mixed
    {
        $lock = $this->lock();

        try {
            $this->repairIfBroken('before');
            $result = $fn();
            $this->repairIfBroken('after');

            return $result;
        } finally {
            $this->unlock($lock);
        }
    }

    /** L'arbre a-t-il été reconstruit pendant le dernier run() ? */
    public function rebuilt(): bool
    {
        return $this->rebuilt;
    }

    /**
     * Description de la première incohérence trouvée, ou null si l'arbre est sain.
     *
     * Incohérences qui faussent les déplacements : bornes lft/rgt en double, catégories
     * sœurs qui se chevauchent, catégorie hors des bornes de son parent ou de mauvais niveau.
     * Les TROUS dans la numérotation (suppressions SQL directes, migrations) sont inoffensifs :
     * les déplacements du cœur raisonnent en largeur de sous-arbre, pas en numéros consécutifs.
     */
    public function problem(): ?string
    {
        $t = $this->db->quoteName('#__categories');

        $bounds = $this->db->setQuery(
            'SELECT COUNT(*) AS total, COUNT(DISTINCT v) AS uniq FROM ('
            . 'SELECT lft AS v FROM ' . $t . ' UNION ALL SELECT rgt AS v FROM ' . $t . ') b'
        )->loadObject();

        if ($bounds && (int) $bounds->uniq !== (int) $bounds->total) {
            return 'duplicate lft/rgt bounds';
        }

        $outside = (int) $this->db->setQuery(
            'SELECT COUNT(*) FROM ' . $t . ' c INNER JOIN ' . $t . ' p ON p.id = c.parent_id'
            . ' WHERE c.lft <= p.lft OR c.rgt >= p.rgt OR c.lft >= c.rgt OR c.level <> p.level + 1'
        )->loadResult();

        if ($outside > 0) {
            return 'category outside its parent bounds';
        }

        $overlap = (int) $this->db->setQuery(
            'SELECT COUNT(*) FROM ' . $t . ' a INNER JOIN ' . $t . ' b ON b.parent_id = a.parent_id AND b.id > a.id'
            . ' WHERE a.lft < b.rgt AND b.lft < a.rgt'
        )->loadResult();

        return $overlap > 0 ? 'overlapping sibling categories' : null;
    }

    private function repairIfBroken(string $when): void
    {
        if ($when === 'before') {
            $this->rebuilt = false;
        }

        $problem = $this->problem();

        if ($problem === null) {
            return;
        }

        $table = new CategoryTable($this->db);

        if (!$table->rebuild()) {
            throw new McpToolException(
                'The category tree is inconsistent (' . $problem . ') and could not be rebuilt automatically. '
                . 'Rebuild it in Content > Categories (Rebuild button), then retry.'
            );
        }

        $this->rebuilt = true;
        $this->log('Category tree rebuilt ' . $when . ' an MCP write (' . $problem . ')');

        $still = $this->problem();

        if ($still !== null) {
            // Ex. catégories orphelines (parent supprimé) : rebuild() ne les parcourt pas.
            throw new McpToolException(
                'The category tree is still inconsistent after an automatic rebuild (' . $still . '), probably '
                . 'orphan categories. Check the categories in the administrator before moving categories.'
            );
        }
    }

    /** @return string|null nom du verrou pris (null : base sans GET_LOCK) */
    private function lock(): ?string
    {
        if (!str_contains(strtolower((string) $this->db->getServerType()), 'mysql')) {
            return null;
        }

        // Un verrou par base + préfixe (plusieurs sites peuvent partager un serveur MySQL).
        $schema = (string) $this->db->setQuery('SELECT DATABASE()')->loadResult();
        $name   = 'smcp_cattree_' . md5($schema . '|' . $this->db->getPrefix());

        $got = $this->db->setQuery('SELECT GET_LOCK(' . $this->db->quote($name) . ', ' . self::LOCK_WAIT . ')')->loadResult();

        if ((string) $got !== '1') {
            throw new McpToolException(
                'Another category change is still running on this site (a previous call may not have finished '
                . 'yet, e.g. search reindexing after a move). Wait a minute, check the category with '
                . 'get_category, then retry: do not repeat the change blindly.'
            );
        }

        return $name;
    }

    private function unlock(?string $name): void
    {
        if ($name === null) {
            return;
        }

        try {
            $this->db->setQuery('SELECT RELEASE_LOCK(' . $this->db->quote($name) . ')')->loadResult();
        } catch (\Throwable) {
            // Verrou libéré de toute façon à la fermeture de la connexion.
        }
    }

    private function log(string $msg): void
    {
        static $ready = false;

        if (!$ready) {
            Log::addLogger(['text_file' => 'sensomcp_content.log.php'], Log::ALL, ['plg_sensomcp_content']);
            $ready = true;
        }

        Log::add($msg, Log::WARNING, 'plg_sensomcp_content');
    }
}
