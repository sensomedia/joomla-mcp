<?php
/**
 * @copyright (C) 2026 Sensomedia. All rights reserved.
 * @license   GNU General Public License version 2 or later
 */

namespace Sensomedia\Component\Sensomcp\Administrator\Controller;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Sensomedia\Component\Sensomcp\Administrator\Connection\ConnectionManager;
use Sensomedia\Component\Sensomcp\Administrator\Connection\ConnectionProviderInterface;
use Sensomedia\Component\Sensomcp\Administrator\Helper\ApiLoginGroups;
use Sensomedia\Component\Sensomcp\Administrator\Helper\CredentialStore;

\defined('_JEXEC') or die;

/**
 * Vue Réglages : ajout / retrait automatique des blocs .htaccess des directives
 * serveur (voir Helper\Htaccess). L'ajout est vérifié par les sondes et annulé
 * s'il casse le site ou reste sans effet.
 */
class SettingsController extends BaseController
{
    public function htaccessAdd(): void
    {
        $this->run('applyHtaccess');
    }

    public function htaccessRemove(): void
    {
        $this->run('removeHtaccess');
    }

    /** Carte Connexion OAuth : .htaccess d'abord, découverte sous /api/ sinon. */
    public function oauthRepair(): void
    {
        $model = $this->guard('', true);

        if ($model === null) {
            return;
        }

        $res  = $model->repairOauth();
        $back = 'index.php?option=com_sensomcp&view=settings';

        switch ($res['status']) {
            case 'htaccess':
                $this->app->enqueueMessage(Text::sprintf('COM_SENSOMCP_OAUTH_REPAIRED_HTACCESS', (string) $res['file']), 'message');

                if (!empty($res['backup'])) {
                    $this->app->enqueueMessage(Text::sprintf('COM_SENSOMCP_HTACCESS_BACKUP', $res['backup']), 'message');
                }
                break;

            case 'fallback':
                $this->app->enqueueMessage(Text::_('COM_SENSOMCP_OAUTH_REPAIRED_FALLBACK'), 'message');
                break;

            case 'failed':
                $this->app->enqueueMessage(Text::_('COM_SENSOMCP_OAUTH_REPAIR_FAILED'), 'error');
                $back .= '&oauth_manual=1';
                break;

            default:
                $this->app->enqueueMessage(Text::_('COM_SENSOMCP_SERVER_OK'), 'message');
        }

        $this->setRedirect(Route::_($back, false));
    }

    public function oauthFallbackOn(): void
    {
        $model = $this->guard();

        if ($model === null) {
            return;
        }

        $ok = $model->enableDiscoveryFallback();

        $this->setRedirect(
            Route::_('index.php?option=com_sensomcp&view=settings' . ($ok ? '' : '&oauth_manual=1'), false),
            Text::_($ok ? 'COM_SENSOMCP_OAUTH_FALLBACK_ENABLED' : 'COM_SENSOMCP_OAUTH_FALLBACK_NOEFFECT'),
            $ok ? 'message' : 'error'
        );
    }

    public function oauthFallbackOff(): void
    {
        $model = $this->guard();

        if ($model === null) {
            return;
        }

        $model->disableDiscoveryFallback();

        $this->setRedirect(
            Route::_('index.php?option=com_sensomcp&view=settings', false),
            Text::_('COM_SENSOMCP_OAUTH_FALLBACK_DISABLED'),
            'message'
        );
    }

    /** Active un plugin requis (`plugin` = folder.element) ou tous (`plugin` vide). */
    public function pluginsEnable(): void
    {
        $model = $this->guard('core.edit.state');

        if ($model === null) {
            return;
        }

        $count = $model->enableRequiredPlugins($this->app->input->getString('plugin', ''));

        $this->setRedirect(
            Route::_('index.php?option=com_sensomcp&view=settings', false),
            Text::plural('COM_SENSOMCP_PLUGINS_ENABLED_N', $count),
            $count > 0 ? 'message' : 'warning'
        );
    }

    public function tokenGroupAdd(): void
    {
        $this->tokenGroup('add');
    }

    public function tokenGroupRemove(): void
    {
        $this->tokenGroup('remove');
    }

    private function tokenGroup(string $action): void
    {
        $model = $this->guard('core.edit');

        if ($model === null) {
            return;
        }

        $res = $model->changeTokenGroup($action, $this->app->input->getInt('group_id', 0));

        [$key, $type] = match ($res) {
            'ok'    => [$action === 'add' ? 'COM_SENSOMCP_TOKEN_GROUP_ADDED' : 'COM_SENSOMCP_TOKEN_GROUP_REMOVED', 'message'],
            'last'  => ['COM_SENSOMCP_TOKEN_GROUP_LAST', 'warning'],
            default => ['COM_SENSOMCP_TOKEN_GROUP_INVALID', 'error'],
        };

        $this->setRedirect(Route::_('index.php?option=com_sensomcp&view=settings', false), Text::_($key), $type);
    }

    public function apiLoginGroupAdd(): void
    {
        $this->apiLoginGroup('add');
    }

    public function apiLoginGroupRemove(): void
    {
        $this->apiLoginGroup('remove');
    }

    /** Droit core.login.api (configuration globale) : core.admin global exigé, comme l'écran Permissions. */
    private function apiLoginGroup(string $action): void
    {
        $model = $this->guard();

        if ($model === null) {
            return;
        }

        $back = Route::_('index.php?option=com_sensomcp&view=settings', false);

        if (!ApiLoginGroups::canEdit()) {
            $this->setRedirect($back, Text::_('JERROR_ALERTNOAUTHOR'), 'error');

            return;
        }

        $res = ApiLoginGroups::change($action, $this->app->input->getInt('group_id', 0));

        [$key, $type] = match ($res) {
            'ok'     => [$action === 'add' ? 'COM_SENSOMCP_API_LOGIN_ADDED' : 'COM_SENSOMCP_API_LOGIN_REMOVED', 'message'],
            'super'  => ['COM_SENSOMCP_API_LOGIN_SUPER', 'warning'],
            'denied' => ['', 'error'],
            default  => ['COM_SENSOMCP_TOKEN_GROUP_INVALID', 'error'],
        };

        // 'denied' : le modèle du cœur a déjà posé son message d'erreur.
        $this->setRedirect($back, $key !== '' ? Text::_($key) : null, $type);
    }

    // ---- Connexions externes (1.8.0) : core.admin Senso MCP + core.admin global ----

    /** Enregistre (ou remplace) le secret d'une connexion, puis la teste. */
    public function connectionSave(): void
    {
        [$provider, $back] = $this->connectionGuard();

        if ($provider === null) {
            return;
        }

        $secret = trim((string) $this->app->input->post->get('secret', '', 'raw'));

        if ($secret === '') {
            $this->setRedirect($back, Text::_('COM_SENSOMCP_CONN_SECRET_EMPTY'), 'warning');

            return;
        }

        try {
            $meta = $provider->validateSecret($secret);
        } catch (\InvalidArgumentException $e) {
            $this->setRedirect($back, $e->getMessage(), 'error');

            return;
        }

        $id       = $provider->getId();
        $replaced = CredentialStore::exists($id);

        // Les choix déjà faits (propriétés supplémentaires…) survivent au remplacement de la clé.
        $meta = array_merge(CredentialStore::meta($id) ?? [], $meta);

        CredentialStore::put($id, $secret, $meta, (int) $this->app->getIdentity()->id);
        $this->logConnection($replaced ? 'COM_SENSOMCP_CONN_LOG_REPLACED' : 'COM_SENSOMCP_CONN_LOG_SAVED', $provider->getTitle());
        $this->app->enqueueMessage(Text::sprintf('COM_SENSOMCP_CONN_SAVED', $provider->getTitle()), 'message');

        $this->runTest($provider, $secret, $meta);
        sodium_memzero($secret);
        $this->setRedirect($back);
    }

    public function connectionTest(): void
    {
        [$provider, $back] = $this->connectionGuard();

        if ($provider === null) {
            return;
        }

        $secret = CredentialStore::get($provider->getId());

        if ($secret === null) {
            $this->setRedirect($back, Text::_('COM_SENSOMCP_CONN_UNREADABLE'), 'error');

            return;
        }

        $this->runTest($provider, $secret, CredentialStore::meta($provider->getId()) ?? []);
        sodium_memzero($secret);
        $this->setRedirect($back);
    }

    public function connectionChoices(): void
    {
        [$provider, $back] = $this->connectionGuard();

        if ($provider === null) {
            return;
        }

        $id = $provider->getId();

        if (!CredentialStore::exists($id)) {
            $this->setRedirect($back, Text::_('COM_SENSOMCP_CONN_NOT_CONFIGURED'), 'warning');

            return;
        }

        $values = array_values(array_filter(
            array_map('strval', (array) $this->app->input->post->get('choices', [], 'array')),
            static fn (string $v): bool => $v !== '' && \strlen($v) <= 255
        ));

        CredentialStore::setMeta($id, $provider->applyChoices(CredentialStore::meta($id) ?? [], $values));
        $this->logConnection('COM_SENSOMCP_CONN_LOG_CHOICES', $provider->getTitle());
        $this->setRedirect($back, Text::_('COM_SENSOMCP_CONN_CHOICES_SAVED'), 'message');
    }

    public function connectionDelete(): void
    {
        [$provider, $back] = $this->connectionGuard();

        if ($provider === null) {
            return;
        }

        CredentialStore::delete($provider->getId());
        $this->logConnection('COM_SENSOMCP_CONN_LOG_DELETED', $provider->getTitle());
        $this->setRedirect($back, Text::sprintf('COM_SENSOMCP_CONN_DELETED', $provider->getTitle()), 'message');
    }

    /**
     * CSRF + core.admin Senso MCP + core.admin global (identifiants d'accès à une API tierce,
     * même niveau que l'écriture du .htaccess) ; renvoie [fournisseur, URL de retour].
     *
     * @return array{0: ?ConnectionProviderInterface, 1: string}
     */
    private function connectionGuard(): array
    {
        $back = Route::_('index.php?option=com_sensomcp&view=settings#sensomcp-connections', false);

        if ($this->guard('', true) === null) {
            return [null, $back];
        }

        $provider = ConnectionManager::get($this->app->input->getCmd('provider', ''));

        if ($provider === null) {
            $this->setRedirect($back, Text::_('COM_SENSOMCP_CONN_UNKNOWN'), 'error');

            return [null, $back];
        }

        return [$provider, $back];
    }

    /** @param array<string,mixed> $meta */
    private function runTest(ConnectionProviderInterface $provider, string $secret, array $meta): void
    {
        try {
            $res = $provider->test($secret, $meta);
        } catch (\Throwable $e) {
            $this->app->enqueueMessage(Text::sprintf('COM_SENSOMCP_CONN_TEST_FAILED', $e->getMessage()), 'error');

            return;
        }

        CredentialStore::setMeta($provider->getId(), $res['meta']);

        foreach ($res['messages'] as $m) {
            $this->app->enqueueMessage($m['text'], \in_array($m['type'], ['message', 'warning', 'error', 'info'], true) ? $m['type'] : 'info');
        }
    }

    /** Journal des actions Joomla (jamais de contenu secret). */
    private function logConnection(string $key, string $title): void
    {
        $user = $this->app->getIdentity();

        try {
            /** @var \Joomla\Component\Actionlogs\Administrator\Model\ActionlogModel $model */
            $model = $this->app->bootComponent('com_actionlogs')->getMVCFactory()->createModel('Actionlog', 'Administrator', ['ignore_request' => true]);
            $model->addLog([[
                'action'      => 'update',
                'title'       => $title,
                'userid'      => (int) $user->id,
                'username'    => (string) $user->username,
                'accountlink' => 'index.php?option=com_users&task=user.edit&id=' . (int) $user->id,
            ]], $key, 'com_sensomcp.connection', (int) $user->id);
        } catch (\Throwable) {
            // Journal indisponible : ne bloque pas l'action.
        }
    }

    /**
     * Jeton CSRF + core.admin sur Senso MCP (+ $pluginsAction sur com_plugins quand
     * l'action modifie un autre plugin, + core.admin global si $global : écriture du .htaccess) ;
     * renvoie le modèle, ou null après redirection.
     */
    private function guard(string $pluginsAction = '', bool $global = false): ?\Sensomedia\Component\Sensomcp\Administrator\Model\SettingsModel
    {
        $this->checkToken();

        $user = $this->app->getIdentity();

        if (!$user->authorise('core.admin', 'com_sensomcp') || ($pluginsAction !== '' && !$user->authorise($pluginsAction, 'com_plugins'))
            || ($global && !$user->authorise('core.admin'))) {
            $this->setRedirect(Route::_('index.php?option=com_sensomcp&view=settings', false), Text::_('JERROR_ALERTNOAUTHOR'), 'error');

            return null;
        }

        return $this->getModel('Settings');
    }

    private function run(string $method): void
    {
        $this->checkToken();

        $back = Route::_('index.php?option=com_sensomcp&view=settings', false);

        // Écriture du .htaccess du site : core.admin global (Super User) en plus de core.admin sur Senso MCP,
        // une règle serveur pouvant rendre tout le site inaccessible.
        $user = $this->app->getIdentity();

        if (!$user->authorise('core.admin', 'com_sensomcp') || !$user->authorise('core.admin')) {
            $this->setRedirect($back, Text::_('JERROR_ALERTNOAUTHOR'), 'error');

            return;
        }

        /** @var \Sensomedia\Component\Sensomcp\Administrator\Model\SettingsModel $model */
        $model = $this->getModel('Settings');
        $res   = $model->{$method}($this->app->input->getCmd('directive', ''));
        $file  = (string) ($res['file'] ?? '');

        [$key, $type] = match ($res['status']) {
            'ok'          => [$method === 'applyHtaccess' ? 'COM_SENSOMCP_HTACCESS_OK' : 'COM_SENSOMCP_HTACCESS_REMOVED', 'message'],
            'noeffect'    => ['COM_SENSOMCP_HTACCESS_NOEFFECT', 'warning'],
            'broke'       => ['COM_SENSOMCP_HTACCESS_BROKE', 'error'],
            'notwritable' => ['COM_SENSOMCP_HTACCESS_NOTWRITABLE', 'error'],
            'nodir'       => ['COM_SENSOMCP_HTACCESS_NODIR', 'error'],
            default       => ['COM_SENSOMCP_HTACCESS_FAILED', 'error'],
        };

        $this->app->enqueueMessage(Text::sprintf($key, $file), $type);

        if (!empty($res['backup']) && $res['status'] === 'ok') {
            $this->app->enqueueMessage(Text::sprintf('COM_SENSOMCP_HTACCESS_BACKUP', $res['backup']), 'message');
        }

        $this->setRedirect($back);
    }
}
