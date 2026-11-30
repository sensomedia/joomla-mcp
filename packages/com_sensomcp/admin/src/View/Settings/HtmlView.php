<?php
/**
 * @copyright (C) 2026 Sensomedia. All rights reserved.
 * @license   GNU General Public License version 2 or later
 */

namespace Sensomedia\Component\Sensomcp\Administrator\View\Settings;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\User\UserFactoryInterface;
use Sensomedia\Component\Sensomcp\Administrator\Connection\ConnectionManager;
use Sensomedia\Component\Sensomcp\Administrator\Helper\CredentialStore;
use Sensomedia\Component\Sensomcp\Administrator\Helper\ThemeHelper;

\defined('_JEXEC') or die;

class HtmlView extends BaseHtmlView
{
    public string $theme      = '';
    public string $themeMode = '';
    public string $endpoint   = '';
    public string $server     = '';
    public string $basePath   = '';
    public array $plugins     = [];
    public array $checks      = [];
    public array $directives  = [];
    public string $configJson = '';
    public array $tools       = [];
    public string $hostRequest = '';
    public bool $oauthManual   = false;
    public array $tokenGroups  = [];
    public array $apiLogin     = [];
    public array $noToken      = [];
    public bool $apiLoginEdit  = false;
    /** @var list<array<string,mixed>> Connexions externes (1.8.0), jamais de secret. */
    public array $connections  = [];
    public bool $connectionsEdit = false;

    public function display($tpl = null)
    {
        $model             = $this->getModel();
        $this->hostRequest = $model->getHostRequest();
        $this->tokenGroups = $model->getTokenGroups();
        $this->noToken      = $model->getUsersWithoutToken();
        $this->apiLogin     = \Sensomedia\Component\Sensomcp\Administrator\Helper\ApiLoginGroups::status();
        $this->apiLoginEdit = \Sensomedia\Component\Sensomcp\Administrator\Helper\ApiLoginGroups::canEdit();
        $this->oauthManual = Factory::getApplication()->input->getInt('oauth_manual', 0) === 1;
        $this->endpoint   = $model->getEndpoint();
        $this->server     = $model->getServer();
        $this->basePath   = $model->basePath();
        $this->plugins    = $model->getPluginStatus();
        $this->checks     = $model->getChecks();
        $this->directives = $model->getDirectives();
        $this->configJson = $model->getConfigJson();
        $this->tools      = $model->getTools();
        $this->connections = $this->buildConnections();
        $identity          = Factory::getApplication()->getIdentity();
        $this->connectionsEdit = $identity->authorise('core.admin', 'com_sensomcp') && $identity->authorise('core.admin');

        $this->theme = ThemeHelper::key();
        $this->themeMode = ThemeHelper::mode();
        ThemeHelper::load();

        ToolbarHelper::title('Senso MCP', 'cog');

        if (Factory::getApplication()->getIdentity()->authorise('core.admin', 'com_sensomcp')) {
            ToolbarHelper::preferences('com_sensomcp');
        }

        parent::display($tpl);
    }

    /** @return list<array<string,mixed>> */
    private function buildConnections(): array
    {
        $out = [];

        foreach (ConnectionManager::all() as $id => $provider) {
            $status = CredentialStore::status($id);
            $meta   = CredentialStore::meta($id) ?? [];
            $by     = '';

            if ($status['created_by'] > 0) {
                $u  = Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($status['created_by']);
                $by = (string) ($u->name ?: $u->username);
            }

            try {
                $summary = $status['configured'] ? $provider->describe($meta) : [];
                $choices = $status['configured'] ? $provider->getChoices($meta) : ['label' => '', 'hint' => '', 'items' => []];
            } catch (\Throwable) {
                $summary = [];
                $choices = ['label' => '', 'hint' => '', 'items' => []];
            }

            $out[] = [
                'id'          => $id,
                'title'       => $provider->getTitle(),
                'help'        => $provider->getHelpHtml(),
                'secretLabel' => $provider->getSecretLabel(),
                'secretHint'  => $provider->getSecretHint(),
                'status'      => $status,
                'by'          => $by,
                'summary'     => $summary,
                'choices'     => $choices,
            ];
        }

        return $out;
    }
}
