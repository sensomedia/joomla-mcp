<?php
/**
 * @copyright (C) 2026 Sensomedia. All rights reserved.
 * @license   GNU General Public License version 2 or later
 */

namespace Sensomedia\Component\Sensomcp\Administrator\Event;

use Joomla\Event\Event;
use Sensomedia\Component\Sensomcp\Administrator\Connection\ConnectionProviderInterface;

\defined('_JEXEC') or die;

/**
 * `onSensomcpCollectConnections` : les plugins sensomcp y déclarent leurs connexions externes
 * (écran Réglages → Connexions externes).
 *
 * @since 1.8.0
 */
final class CollectConnectionsEvent extends Event
{
    /** @var array<string, ConnectionProviderInterface> */
    private array $providers = [];

    public function __construct()
    {
        parent::__construct('onSensomcpCollectConnections', []);
    }

    public function addProvider(ConnectionProviderInterface $provider): void
    {
        $this->providers[$provider->getId()] = $provider;
    }

    /** @return array<string, ConnectionProviderInterface> */
    public function getProviders(): array
    {
        return $this->providers;
    }
}
