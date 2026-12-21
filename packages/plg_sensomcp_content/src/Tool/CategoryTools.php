<?php
/**
 * @copyright (C) 2026 Sensomedia. All rights reserved.
 * @license   GNU General Public License version 2 or later
 */

namespace Sensomedia\Plugin\Sensomcp\Content\Tool;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Table\Category as CategoryTable;
use Joomla\CMS\User\User;
use Joomla\Component\Content\Site\Helper\RouteHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
use Sensomedia\Component\Sensomcp\Administrator\Mcp\FormGate;
use Sensomedia\Component\Sensomcp\Administrator\Mcp\ActionLogContext;
use Sensomedia\Component\Sensomcp\Administrator\Mcp\McpToolException;
use Sensomedia\Component\Sensomcp\Administrator\Mcp\ToolRegistry;
use Sensomedia\Plugin\Sensomcp\Content\Support\CategoryTreeGuard;
use Sensomedia\Plugin\Sensomcp\Content\Support\ContentAcl;
use Sensomedia\Plugin\Sensomcp\Content\Support\ResolvesPublicUrls;

\defined('_JEXEC') or die;

/**
 * Outils MCP pour les catégories com_content (context com_content.article).
 * Écritures via le modèle Administrator de com_categories (gère le nested set).
 */
final class CategoryTools
{
    use ResolvesPublicUrls;

    private const EXTENSION = 'com_content';

    public function __construct(private User $user, private bool $allowWrite)
    {
    }

    public function register(ToolRegistry $registry): void
    {
        $registry->declareScope('content.read', 'PLG_SENSOMCP_CONTENT_SCOPE_READ');

        $registry->register(
            'list_categories',
            'List published com_content categories (id, title, level, path). '
            . 'Useful to find the catid before creating an article.',
            ['type' => 'object', 'properties' => new \stdClass()],
            fn (array $a) => $this->listCategories(),
            'content.read'
        );

        $registry->register(
            'get_category',
            'Get a com_content category by id (title, alias, parent, path, state, description, language, url, '
            . 'fields = custom field values keyed by field name).',
            [
                'type'       => 'object',
                'properties' => ['id' => ['type' => 'integer', 'description' => 'Category id.']],
                'required'   => ['id'],
            ],
            fn (array $a) => $this->getCategory((int) ($a['id'] ?? 0)),
            'content.read'
        );

        $registry->register(
            'list_category_fields',
            'List the custom fields (com_fields, context com_content.categories) applicable to categories: '
            . 'name, title, type, group, required, default, options (and "subform" structure for subform fields: '
            . 'sub-field keys field<ID>, repeatable, example). With category_id, only the fields assigned '
            . 'to that category (plus unassigned ones). Call this before setting the "fields" argument of '
            . 'create_category / update_category. For article fields use list_article_fields.',
            [
                'type'       => 'object',
                'properties' => [
                    'category_id' => ['type' => 'integer', 'description' => 'Category id to filter by assignment (optional).'],
                ],
            ],
            fn (array $a) => $this->listCategoryFields((int) ($a['category_id'] ?? 0)),
            'content.read'
        );

        if (!$this->allowWrite) {
            return;
        }

        $registry->declareScope('content.write', 'PLG_SENSOMCP_CONTENT_SCOPE_WRITE');

        $registry->register(
            'create_category',
            'Create a com_content category. parent_id defaults to 1 (root). state: 0 unpublished, 1 published.',
            [
                'type'       => 'object',
                'properties' => [
                    'title'       => ['type' => 'string', 'description' => 'Category title.'],
                    'parent_id'   => ['type' => 'integer', 'description' => 'Parent category id (default 1 = root).'],
                    'alias'       => ['type' => 'string', 'description' => 'Alias (auto-generated if empty).'],
                    'description' => ['type' => 'string', 'description' => 'Category description (HTML).'],
                    'state'       => ['type' => 'integer', 'enum' => [0, 1], 'description' => '0 unpublished, 1 published.'],
                    'language'    => ['type' => 'string', 'description' => 'Language code or * (default *).'],
                    'metadesc'        => ['type' => 'string', 'description' => 'Meta description (SEO).'],
                    'image'           => ['type' => 'string', 'description' => 'Category image: media path or URL.'],
                    'image_alt'       => ['type' => 'string', 'description' => 'Category image alt text.'],
                    'image_alt_empty' => ['type' => 'boolean', 'description' => 'Mark the alt text as intentionally empty (decorative image).'],
                    'fields'          => self::fieldsSchema(),
                ],
                'required'   => ['title'],
            ],
            fn (array $a) => $this->createCategory($a),
            'content.write',
            ['acl' => static function (User $me, array $a): bool {
                if ($a === []) {
                    return ContentAcl::anyCategory($me, 'core.create');
                }

                $parent = (int) ($a['parent_id'] ?? 1);

                return (bool) $me->authorise('core.create', $parent > 1 ? 'com_content.category.' . $parent : 'com_content');
            }]
        );

        $registry->register(
            'update_category',
            'Update an existing com_content category. Only provided fields are changed. A category moved to '
            . 'another parent is placed last under it; use reorder_category to change its position.',
            [
                'type'       => 'object',
                'properties' => [
                    'id'          => ['type' => 'integer', 'description' => 'Category id.'],
                    'title'       => ['type' => 'string'],
                    'alias'       => ['type' => 'string', 'description' => 'New alias (URL segment, made URL-safe); "" regenerates it from the title. Must be free among the categories sharing the same parent: the update fails otherwise. The path of the category and of its children is rebuilt; old URLs are not redirected (use create_redirect).'],
                    'parent_id'   => ['type' => 'integer'],
                    'description' => ['type' => 'string'],
                    'state'       => ['type' => 'integer', 'enum' => [0, 1]],
                    'language'    => ['type' => 'string'],
                    'metadesc'        => ['type' => 'string', 'description' => 'Meta description (SEO).'],
                    'image'           => ['type' => 'string', 'description' => 'Category image: media path or URL. Empty string removes it.'],
                    'image_alt'       => ['type' => 'string', 'description' => 'Category image alt text.'],
                    'image_alt_empty' => ['type' => 'boolean', 'description' => 'Mark the alt text as intentionally empty (decorative image).'],
                    'fields'          => self::fieldsSchema(),
                ],
                'required'   => ['id'],
            ],
            fn (array $a) => $this->updateCategory($a),
            'content.write',
            ['acl' => static fn (User $me, array $a): bool => $a === []
                ? ContentAcl::anyCategory($me, 'core.edit')
                : (bool) $me->authorise(
                    'core.edit',
                    (int) ($a['id'] ?? 0) > 0 ? 'com_content.category.' . (int) $a['id'] : 'com_content'
                )]
        );

        $registry->register(
            'reorder_category',
            'Change the position of a com_content category among its siblings (same parent). Provide '
            . "before_id or after_id (a sibling sharing the category's parent), or position = first / last. "
            . 'Use update_category (parent_id) first to move it under a different parent.',
            [
                'type'       => 'object',
                'properties' => [
                    'id'        => ['type' => 'integer', 'description' => 'Category to move.'],
                    'before_id' => ['type' => 'integer', 'description' => 'Place it just before this sibling category.'],
                    'after_id'  => ['type' => 'integer', 'description' => 'Place it just after this sibling category.'],
                    'position'  => ['type' => 'string', 'enum' => ['first', 'last'], 'description' => 'Place it first or last under its parent (instead of before_id / after_id).'],
                ],
                'required'   => ['id'],
            ],
            fn (array $a) => $this->reorderCategory($a),
            'content.write',
            ['acl' => static fn (User $me, array $a): bool => $a === []
                ? ContentAcl::anyCategory($me, 'core.edit.state')
                : (bool) $me->authorise(
                    'core.edit.state',
                    (int) ($a['id'] ?? 0) > 0 ? 'com_content.category.' . (int) $a['id'] : 'com_content'
                )]
        );

        $registry->register(
            'delete_category',
            'Delete one or more com_content categories. Trashed first, then removed. '
            . 'A category that still contains items or subcategories cannot be deleted.',
            [
                'type'       => 'object',
                'properties' => [
                    'ids'       => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Category ids.'],
                    'permanent' => ['type' => 'boolean', 'description' => 'true = permanent deletion; false (default) = trash.'],
                ],
                'required'   => ['ids'],
            ],
            fn (array $a) => $this->deleteCategory($a),
            'content.write',
            ['acl' => ['core.delete', 'com_content']]
        );
    }

    // ---------------------------------------------------------------------

    /** Valeurs de champs personnalisés du contexte com_content.categories. */
    private function fields(): FieldsSupport
    {
        return new FieldsSupport(FieldsSupport::CATEGORY);
    }

    private static function fieldsSchema(): array
    {
        return [
            'type'        => 'object',
            'description' => 'Custom field values keyed by field name (discover with list_category_fields). '
                . 'Only fields assigned to the category are applied; others are reported as ignored. '
                . 'Complex values (subform rows, multi-select) are passed as arrays. Subform fields: list_category_fields '
                . 'returns their "subform" structure; send a list of rows keyed by the sub-field key (field<ID>). A subform '
                . 'with unknown keys is refused ("invalid") and not saved.',
        ];
    }

    private function listCategoryFields(int $categoryId): array
    {
        return ['context' => FieldsSupport::CATEGORY, 'category_id' => $categoryId, 'fields' => $this->fields()->listFor($categoryId)];
    }

    private function model()
    {
        // CategoryModel::publish() lit l'extension depuis l'input de la requête
        // (absent en contexte API) → on l'injecte, sinon l'événement
        // onCategoryChangeState reçoit un context null (TypeError).
        Factory::getApplication()->getInput()->set('extension', self::EXTENSION);

        $model = Factory::getApplication()->bootComponent('com_categories')
            ->getMVCFactory()->createModel('Category', 'Administrator', ['ignore_request' => true]);

        $model->setState('category.extension', self::EXTENSION);
        $model->setState('category.type', 'other');

        return $model;
    }

    /** Enregistre les chemins de formulaires (comme pour les articles). */
    private function form($model, array $data): Form
    {
        FormGate::useAdminForms('com_categories');

        $form = $model->getForm($data + ['extension' => self::EXTENSION], false);

        if (!$form instanceof Form) {
            throw new McpToolException('Could not load the category form: ' . $this->modelErrors($model));
        }

        return $form;
    }

    /** L'utilisateur du jeton peut-il voir les catégories non publiées ? (éditeur) */
    private function canSeeUnpublished(): bool
    {
        return $this->user->authorise('core.edit', 'com_content')
            || $this->user->authorise('core.edit.state', 'com_content');
    }

    /**
     * Catégories com_content via le modèle Administrator « Categories » (celui de la
     * liste du back-office, J5/J6) : filtre d'extension, niveaux d'accès de
     * l'utilisateur, ordre de l'arbre (lft). Racine exclue (extension « system »).
     *
     * @param string $published '1' ou '*' (tous états)
     *
     * @return list<object>
     */
    private function categoryItems(string $published): array
    {
        $model = Factory::getApplication()->bootComponent('com_categories')
            ->getMVCFactory()->createModel('Categories', 'Administrator', ['ignore_request' => true]);

        $model->setState('filter.extension', self::EXTENSION);
        $model->setState('filter.published', $published);
        $model->setState('list.ordering', 'a.lft');
        $model->setState('list.direction', 'ASC');
        $model->setState('list.start', 0);
        $model->setState('list.limit', 0);

        return (array) $model->getItems();
    }

    private function listCategories(): array
    {
        $out = [];

        // §5 ACL : publiées seulement, sauf éditeur (tous états).
        foreach ($this->categoryItems($this->canSeeUnpublished() ? '*' : '1') as $c) {
            $out[] = [
                'id'        => (int) $c->id,
                'title'     => (string) $c->title,
                'level'     => (int) $c->level,
                'path'      => (string) $c->path,
                'language'  => (string) $c->language,
                'parent_id' => (int) $c->parent_id,
            ];
        }

        return ['categories' => $out];
    }

    /** Catégorie com_content via CategoryModel::getItem() (null si absente ou d'une autre extension). */
    private function loadCategory(int $id): ?object
    {
        if ($id <= 0) {
            return null;
        }

        $item = $this->model()->getItem($id);

        return ($item && !empty($item->id) && (string) $item->extension === self::EXTENSION) ? $item : null;
    }

    private function getCategory(int $id): array
    {
        if ($id <= 0) {
            throw new McpToolException("The 'id' parameter is required.");
        }

        $item   = $this->loadCategory($id);
        $levels = array_map('intval', $this->user->getAuthorisedViewLevels() ?: [1]);

        // §5 ACL : niveau d'accès + publiée seulement sauf éditeur ; même réponse « introuvable ».
        if (!$item || !\in_array((int) $item->access, $levels, true)
            || ((int) $item->published !== 1 && !$this->canSeeUnpublished())) {
            throw new McpToolException('Category not found: ' . $id);
        }

        $row = [
            'id'          => (int) $item->id,
            'title'       => (string) $item->title,
            'alias'       => (string) $item->alias,
            'parent_id'   => (int) $item->parent_id,
            'level'       => (int) $item->level,
            'path'        => (string) $item->path,
            'published'   => (int) $item->published,
            'language'    => (string) $item->language,
            'description' => (string) $item->description,
        ];

        $row           = $this->withCategoryUrls($row, $item);
        $row['fields'] = $this->fields()->valuesFor($id, $id);

        return $row;
    }

    /**
     * Injecte `url` (+ `urls` multilingue) pour une catégorie com_content, via le
     * trait partagé {@see ResolvesPublicUrls}. Lien interne de RouteHelper::getCategoryRoute()
     * du cœur, SANS langue (le trait l'ajoute par langue de contenu active).
     *
     * @param array<string,mixed> $result
     * @return array<string,mixed>
     */
    private function withCategoryUrls(array $result, ?object $item): array
    {
        if (!$item) {
            $result['url'] = '';

            return $result;
        }

        $public = $this->isPubliclyVisible((int) $item->published, (int) $item->access);

        return $this->withPublicUrls($result, RouteHelper::getCategoryRoute((int) $item->id), (string) $item->language, $public);
    }

    private function createCategory(array $a): array
    {
        $title = trim((string) ($a['title'] ?? ''));

        if ($title === '') {
            throw new McpToolException("The 'title' parameter is required.");
        }

        $data = [
            'id'          => 0,
            'extension'   => self::EXTENSION,
            'title'       => $title,
            'alias'       => (string) ($a['alias'] ?? ''),
            'parent_id'   => (int) ($a['parent_id'] ?? 1) ?: 1,
            'description' => (string) ($a['description'] ?? ''),
            'published'   => \array_key_exists('state', $a) ? (int) $a['state'] : 1,
            'language'    => (string) ($a['language'] ?? '*'),
            'access'      => (int) Factory::getApplication()->get('access', 1),
            'params'      => [],
            'metadata'    => [],
        ];

        if (\array_key_exists('metadesc', $a)) {
            $data['metadesc'] = (string) $a['metadesc'];
        }

        if (\array_key_exists('image', $a) || \array_key_exists('image_alt', $a)
            || \array_key_exists('image_alt_empty', $a)) {
            $params = new Registry();
            $params->set('image', (string) ($a['image'] ?? ''));
            $params->set('image_alt', (string) ($a['image_alt'] ?? ''));

            if (\array_key_exists('image_alt_empty', $a)) {
                $params->set('image_alt_empty', $a['image_alt_empty'] ? '1' : '0');
            }

            $data['params'] = $params->toArray();
        }

        $model = $this->model();
        $gate  = FormGate::apply($this->form($model, $data), $data, [], ['id', 'extension']);
        $data  = $gate['data'];
        $guard = $this->treeGuard();

        if (!$guard->run(static fn () => $model->save($data))) {
            throw new McpToolException('Create failed: ' . $this->modelErrors($model));
        }

        $catid  = (int) $model->getState('category.id');

        // Les champs d'une catégorie sont affectés par catégorie : l'id n'existe
        // qu'après le save, d'où l'écriture des valeurs a posteriori.
        // AVANT la résolution d'URL : celle-ci demande la page publique, que le site met alors en
        // cache — elle doit déjà contenir les valeurs de champs.
        $fields = !empty($a['fields']) && \is_array($a['fields'])
            ? $this->fields()->setValues($catid, $catid, $a['fields'])
            : null;

        $result = $this->withCategoryUrls(['ok' => true, 'id' => $catid, 'title' => $title], $this->loadCategory($catid));
        $result = $this->withTreeNote($result, $guard);

        if ($gate['ignored']) {
            $result['ignored'] = $gate['ignored'];
        }

        if ($fields !== null) {
            $result['fields'] = $fields;
        }

        return $result;
    }

    private function updateCategory(array $a): array
    {
        $id = (int) ($a['id'] ?? 0);

        if ($id <= 0) {
            throw new McpToolException("The 'id' parameter is required.");
        }

        $model   = $this->model();
        $current = $model->getItem($id);

        if (!$current || !$current->id) {
            throw new McpToolException('Category not found: ' . $id);
        }

        $data = [
            'id'          => $id,
            'extension'   => self::EXTENSION,
            'title'       => (string) ($a['title'] ?? $current->title),
            'parent_id'   => (int) ($a['parent_id'] ?? $current->parent_id),
            'description' => (string) ($a['description'] ?? $current->description),
            'published'   => \array_key_exists('state', $a) ? (int) $a['state'] : (int) $current->published,
            'language'    => (string) ($a['language'] ?? $current->language),
        ];

        // Alias : non fourni → inchangé ; "" → la table le régénère depuis le titre.
        // Unicité par parent et reconstruction du chemin (enfants compris) : Table\Category / CategoryModel.
        if (\array_key_exists('alias', $a)) {
            $data['alias'] = trim((string) $a['alias']);
        }

        // SEO : meta description (colonne #__categories.metadesc).
        if (\array_key_exists('metadesc', $a)) {
            $data['metadesc'] = (string) $a['metadesc'];
        }

        // Image de catégorie : params.image / image_alt / image_alt_empty
        // (préserve les autres paramètres existants).
        if (\array_key_exists('image', $a) || \array_key_exists('image_alt', $a)
            || \array_key_exists('image_alt_empty', $a)) {
            $params = new Registry($current->params ?? []);

            if (\array_key_exists('image', $a)) {
                $params->set('image', (string) $a['image']);
            }

            if (\array_key_exists('image_alt', $a)) {
                $params->set('image_alt', (string) $a['image_alt']);
            }

            if (\array_key_exists('image_alt_empty', $a)) {
                $params->set('image_alt_empty', $a['image_alt_empty'] ? '1' : '0');
            }

            $data['params'] = $params->toArray();
        }

        if ((int) $data['parent_id'] !== (int) $current->parent_id) {
            $parent = (int) $data['parent_id'];

            if (!$this->user->authorise('core.create', $parent > 1 ? 'com_content.category.' . $parent : 'com_content')) {
                throw new McpToolException("Insufficient permission: core.create on category $parent is required to move the category there.");
            }
        }

        $input = $data;

        foreach (['title', 'parent_id', 'description', 'published', 'language'] as $k) {
            if (!\array_key_exists($k === 'published' ? 'state' : $k, $a)) {
                unset($input[$k]);
            }
        }

        $gate = FormGate::apply($this->form($model, $data), $input, FormGate::itemData($current), ['id', 'extension']);
        $data = $gate['data'];

        // save() réécrit toujours lft/rgt en fin de course (rebuild du nœud), même sans
        // changement de parent : sous verrou dans tous les cas.
        $guard = $this->treeGuard();

        if (!$guard->run(static fn () => $model->save($data))) {
            throw new McpToolException('Update failed: ' . $this->modelErrors($model));
        }

        // AVANT la résolution d'URL : celle-ci demande la page publique, que le site met alors en
        // cache — elle doit déjà contenir les valeurs de champs.
        $fields = !empty($a['fields']) && \is_array($a['fields'])
            ? $this->fields()->setValues($id, $id, $a['fields'])
            : null;

        $result = $this->withCategoryUrls(['ok' => true, 'id' => $id], $this->loadCategory($id));
        $result = $this->withTreeNote($result, $guard);

        if ($gate['ignored']) {
            $result['ignored'] = $gate['ignored'];
        }

        if ($fields !== null) {
            $result['fields'] = $fields;
        }

        return $result;
    }

    private function deleteCategory(array $a): array
    {
        $ids = array_values(array_filter(array_map('intval', (array) ($a['ids'] ?? []))));

        if (!$ids) {
            throw new McpToolException("The 'ids' parameter is required (non-empty list).");
        }

        $permanent = (bool) ($a['permanent'] ?? false);
        $model     = $this->model();

        // publish() ET delete() reçoivent $pks PAR RÉFÉRENCE et en retirent
        // (unset) les items déjà dans l'état cible ou refusés par l'ACL, tout
        // en renvoyant true. On leur passe donc des COPIES pour préserver $ids,
        // puis on vérifie l'état réel en base plutôt que la valeur de retour.
        $trash = $ids;

        if (!ActionLogContext::run('com_categories', static function () use ($model, &$trash) {
            return $model->publish($trash, -2);
        })) {
            throw new McpToolException('Trashing failed: ' . $this->modelErrors($model));
        }

        if (!$permanent) {
            return ['ok' => true, 'ids' => $ids, 'trashed' => true];
        }

        $pks   = $ids;
        $guard = $this->treeGuard();
        $guard->run(static function () use ($model, &$pks) {
            return ActionLogContext::run('com_categories', static function () use ($model, &$pks) {
                return $model->delete($pks);
            });
        });

        $remaining = $this->existingIds($ids);
        $deleted   = array_values(array_diff($ids, $remaining));

        if ($remaining) {
            throw new McpToolException(
                'Could not permanently delete category(ies) ' . implode(', ', $remaining)
                . '. A category can only be deleted once it is trashed, empty (no articles) and has no '
                . 'subcategories, and requires the core.delete permission.'
                . ($deleted ? ' Deleted: ' . implode(', ', $deleted) . '.' : '')
            );
        }

        return ['ok' => true, 'ids' => $deleted, 'deleted' => true];
    }

    private function reorderCategory(array $a): array
    {
        $id = (int) ($a['id'] ?? 0);

        if ($id <= 0) {
            throw new McpToolException("The 'id' parameter is required.");
        }

        $before   = isset($a['before_id']) ? (int) $a['before_id'] : 0;
        $after    = isset($a['after_id']) ? (int) $a['after_id'] : 0;
        $position = (string) ($a['position'] ?? '');
        $refId    = $before ?: $after;

        if (!$refId && !\in_array($position, ['first', 'last'], true)) {
            throw new McpToolException("Provide 'before_id', 'after_id' or 'position' (first / last).");
        }

        if ($refId === $id) {
            throw new McpToolException('The reference must be a different category.');
        }

        // Table nested (lft/rgt) : on déplace par référence pour préserver l'arbre
        // (la colonne ordering n'est pas utilisée pour les catégories). Lecture ET
        // déplacement sous verrou : un enregistrement de catégorie encore en cours
        // réécrirait sinon des bornes périmées (voir CategoryTreeGuard).
        $guard = $this->treeGuard();
        $table = $this->model()->getTable();

        $parentId = $guard->run(function () use ($table, $id, $refId, $before, $position): int {
            if (!$table->load($id) || (string) $table->extension !== self::EXTENSION) {
                throw new McpToolException('Category not found: ' . $id);
            }

            $parentId = (int) $table->parent_id;

            if ($refId) {
                $ref = $this->model()->getTable();

                if (!$ref->load($refId) || (string) $ref->extension !== self::EXTENSION) {
                    throw new McpToolException('Reference category not found: ' . $refId);
                }

                if ((int) $ref->parent_id !== $parentId) {
                    throw new McpToolException(
                        'The reference must be a sibling (same parent category). '
                        . 'Use update_category (parent_id) to change the parent.'
                    );
                }

                $ok = $table->moveByReference($refId, $before ? 'before' : 'after', $id);
            } else {
                $ok = $table->moveByReference($parentId, $position === 'first' ? 'first-child' : 'last-child', $id);
            }

            if (!$ok) {
                throw new McpToolException('Reorder failed: ' . ($table->getError() ?: 'unknown error'));
            }

            return $parentId;
        });

        $this->logReorder($id, (string) $table->title);

        return $this->withTreeNote(
            ['ok' => true, 'id' => $id, 'parent_id' => $parentId, 'order' => $this->siblingOrder($parentId)],
            $guard
        );
    }

    private function treeGuard(): CategoryTreeGuard
    {
        return new CategoryTreeGuard(Factory::getContainer()->get(DatabaseInterface::class));
    }

    private function withTreeNote(array $result, CategoryTreeGuard $guard): array
    {
        if ($guard->rebuilt()) {
            $result['tree_rebuilt'] = true;
            $result['note']         = 'The category tree was inconsistent (e.g. two categories with the same position) '
                . 'and has been rebuilt automatically. Check the order of the categories concerned with list_categories.';
        }

        return $result;
    }

    /**
     * Journal des actions : moveByReference() ne déclenche aucun événement (le cœur ne
     * journalise pas non plus le glisser-déposer). Entrée « catégorie modifiée », comme un
     * enregistrement, si le journal est actif pour com_categories.
     */
    private function logReorder(int $id, string $title): void
    {
        try {
            if (!PluginHelper::isEnabled('actionlog', 'joomla')
                || !\in_array('com_categories', (array) ComponentHelper::getParams('com_actionlogs')->get('loggable_extensions', []), true)) {
                return;
            }

            $app   = Factory::getApplication();
            $model = $app->bootComponent('com_actionlogs')->getMVCFactory()
                ->createModel('Actionlog', 'Administrator', ['ignore_request' => true]);

            $model->addLog([[
                'action'      => 'update',
                'type'        => 'PLG_ACTIONLOG_JOOMLA_TYPE_CATEGORY',
                'id'          => $id,
                'title'       => $title,
                'itemlink'    => 'index.php?option=com_categories&task=category.edit&id=' . $id,
                'userid'      => (int) $this->user->id,
                'username'    => (string) $this->user->username,
                'accountlink' => 'index.php?option=com_users&task=user.edit&id=' . (int) $this->user->id,
            ]], 'PLG_SYSTEM_ACTIONLOGS_CONTENT_UPDATED', 'com_categories.category', (int) $this->user->id);
        } catch (\Throwable) {
            // Le journal ne doit jamais faire échouer l'outil.
        }
    }

    /**
     * Ordre courant (par lft) des catégories directes sous un parent, pour la réponse de
     * reorder_category (informatif : le déplacement lui-même passe par moveByReference()).
     * Lu via le modèle Categories, donc limité aux catégories visibles par l'utilisateur.
     */
    private function siblingOrder(int $parentId): array
    {
        $out = [];

        foreach ($this->categoryItems('*') as $c) {
            if ((int) $c->parent_id === $parentId && (int) $c->published >= 0) {
                $out[] = (int) $c->id;
            }
        }

        return $out;
    }

    /** Sous-ensemble des ids encore présents (table Category du cœur, extension com_content). */
    private function existingIds(array $ids): array
    {
        $out   = [];
        $table = new CategoryTable(Factory::getContainer()->get(DatabaseInterface::class));

        foreach ($ids as $id) {
            if ($table->load((int) $id) && (string) $table->extension === self::EXTENSION) {
                $out[] = (int) $id;
            }

            $table->reset();
        }

        return $out;
    }

    private function modelErrors($model): string
    {
        $errors = method_exists($model, 'getErrors') ? $model->getErrors() : [];

        if (!$errors && method_exists($model, 'getError')) {
            $errors = [$model->getError()];
        }

        $errors = array_filter(array_map(
            static fn ($e) => $e instanceof \Throwable ? $e->getMessage() : (string) $e,
            $errors
        ));

        return $errors ? implode(' | ', $errors) : 'unknown error';
    }
}
