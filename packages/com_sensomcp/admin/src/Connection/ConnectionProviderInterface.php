<?php
/**
 * @copyright (C) 2026 Sensomedia. All rights reserved.
 * @license   GNU General Public License version 2 or later
 */

namespace Sensomedia\Component\Sensomcp\Administrator\Connection;

\defined('_JEXEC') or die;

/**
 * Connexion externe déclarée par un plugin sensomcp (Google Search Console…), affichée dans la carte
 * « Connexions externes » de l'écran Réglages. Le cœur gère l'écran, les droits (core.admin global),
 * le stockage chiffré (Helper\CredentialStore) et le journal ; le fournisseur gère la validation, le
 * test et les choix propres à son API. Le secret n'est jamais renvoyé vers l'interface.
 *
 * Fournie via l'événement `onSensomcpCollectConnections` (Event\CollectConnectionsEvent).
 *
 * @since 1.8.0
 */
interface ConnectionProviderInterface
{
    /** Identifiant stable, `[a-z0-9_]` (clé du coffre), ex. `google_gsc`. */
    public function getId(): string;

    /** Titre affiché (déjà traduit). */
    public function getTitle(): string;

    /** Aide de mise en place (HTML de confiance, déjà traduit). */
    public function getHelpHtml(): string;

    /** Libellé et aide du champ de saisie du secret (déjà traduits). */
    public function getSecretLabel(): string;

    public function getSecretHint(): string;

    /**
     * Valide le secret collé (format, cohérence) SANS appel réseau.
     *
     * @return array<string,mixed> métadonnées NON secrètes à conserver (e-mail du compte…)
     * @throws \InvalidArgumentException message traduit, affiché tel quel
     */
    public function validateSecret(string $secret): array;

    /**
     * Test réel de la connexion (appel à l'API tierce).
     *
     * @param  array<string,mixed> $meta
     * @return array{ok:bool, messages:list<array{type:string, text:string}>, meta:array<string,mixed>}
     *         `meta` = métadonnées mises à jour (propriétés détectées…), enregistrées par le cœur
     */
    public function test(string $secret, array $meta): array;

    /**
     * Résumé affiché (jamais de secret).
     *
     * @param  array<string,mixed> $meta
     * @return list<array{label:string, value:string}>
     */
    public function describe(array $meta): array;

    /**
     * Choix proposés (cases à cocher), ex. propriétés supplémentaires autorisées.
     *
     * @param  array<string,mixed> $meta
     * @return array{label:string, hint:string, items:list<array{value:string, label:string, checked:bool, disabled?:bool, note?:string}>}
     *         `items` vide = pas de bloc de choix
     */
    public function getChoices(array $meta): array;

    /**
     * Applique les choix soumis (valeurs cochées) aux métadonnées.
     *
     * @param  array<string,mixed> $meta
     * @param  list<string>        $values
     * @return array<string,mixed>
     */
    public function applyChoices(array $meta, array $values): array;
}
