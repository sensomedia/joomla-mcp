<?php
/**
 * @copyright (C) 2026 Sensomedia. All rights reserved.
 * @license   GNU General Public License version 2 or later
 */

namespace Sensomedia\Plugin\Sensomcp\Content\Support;

use Joomla\CMS\Access\Access;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Router\Route;
use Sensomedia\Component\Sensomcp\Administrator\Mcp\UrlGuard;

\defined('_JEXEC') or die;

/**
 * Construction des URL publiques (SEF) d'une entité de contenu pour les réponses
 * MCP. Une entité `language="*"` étant accessible sous CHAQUE langue de contenu
 * active, on renvoie une URL par langue (map `urls`, clé = code langue) en plus
 * de `url` (langue par défaut). Chaque URL est bâtie par le routeur puis résolue
 * en suivant la redirection 301 canonique du site — de sorte que les alias SEF
 * traduits par un éventuel plugin multilingue (côté parse) soient repris
 * automatiquement, sans couplage. Repli systématique sur l'URL construite.
 */
trait ResolvesPublicUrls
{
    /** Nombre maximal de redirections suivies (coupe toute boucle 301). */
    private const MAX_PUBLIC_URL_HOPS = 5;

    /** @var list<string>|null Cache par requête des langues de contenu actives. */
    private ?array $activeLanguagesCache = null;

    /**
     * Injecte `url` (+ `urls` si multilingue) dans un résultat, à partir de la
     * requête interne d'une entité (SANS `&lang`) et de sa langue.
     *
     * @param array<string,mixed> $result
     * @param string              $queryBase ex. index.php?option=com_content&view=article&id=5:alias&catid=9
     * @param string              $language  langue de l'entité (`*` = toutes)
     * @param bool                $resolve   false = entité invisible pour un visiteur anonyme : on renvoie
     *                                       l'URL construite SANS requête HTTP (voir isPubliclyVisible())
     * @return array<string,mixed>
     */
    private function withPublicUrls(array $result, string $queryBase, string $language, bool $resolve = true): array
    {
        $data          = $this->publicUrlData($queryBase, $language, $resolve);
        $result['url'] = $data['url'];

        if ($data['urls'] !== []) {
            $result['urls'] = $data['urls'];
        }

        return $result;
    }

    /**
     * @return array{url:string, urls:array<string,string>}
     */
    private function publicUrlData(string $queryBase, string $language, bool $resolve = true): array
    {
        // Site monolingue (filtre de langue désactivé) : le routeur ne consomme pas `lang`,
        // qui resterait en `?lang=xx-XX` dans l'URL → une seule URL, sans langue.
        if (!$this->siteIsMultilingual()) {
            $langs = [''];
        } else {
            $langs = ($language === '*') ? $this->activeContentLanguages() : [(string) $language];
        }

        $built = [];

        foreach ($langs as $code) {
            $query        = $queryBase . ($code !== '' && $code !== '*' ? '&lang=' . $code : '');
            $built[$code] = Route::link('site', $query, false, Route::TLS_IGNORE, true);
        }

        if ($built === []) {
            return ['url' => '', 'urls' => []];
        }

        $urls    = $resolve ? $this->resolvePublicUrls($built) : $built;
        $default = $urls[$this->defaultContentLanguage()] ?? reset($urls);

        // Map exposée seulement pour une entité réellement multilingue (`*` + ≥2 langues).
        return ['url' => (string) $default, 'urls' => \count($urls) > 1 ? $urls : []];
    }

    /**
     * L'entité est-elle visible par un visiteur ANONYME ? Seule une page visible peut être résolue :
     * pour une entité non publiée, hors de ses dates, réservée à un niveau d'accès non public ou rangée
     * dans une catégorie non publique, la requête anonyme reçoit un 404 que plg_system_redirect
     * enregistre (« collecter les URL ») — le gestionnaire de redirections des sites se remplissait des
     * brouillons lus ou créés via MCP (une entrée par langue active). Aucune page canonique n'existe de
     * toute façon dans ce cas : on renvoie l'URL construite.
     *
     * @param object|null $category catégorie de l'entité (published, access), null si sans objet
     */
    private function isPubliclyVisible(int $state, int $access, mixed $publishUp = null, mixed $publishDown = null, ?object $category = null): bool
    {
        $now    = Factory::getDate()->toSql();
        $levels = array_map('intval', Access::getAuthorisedViewLevels(0) ?: [1]);

        if ($state !== 1 || !\in_array($access, $levels, true)
            || (!empty($publishUp) && (string) $publishUp > $now)
            || (!empty($publishDown) && (string) $publishDown < $now)) {
            return false;
        }

        return $category === null
            || ((int) ($category->published ?? 1) === 1 && \in_array((int) ($category->access ?? 1), $levels, true));
    }

    /**
     * Résout en PARALLÈLE (curl_multi) l'URL canonique de chaque URL construite,
     * en suivant les redirections 301 du site (alias SEF traduits côté parse par
     * un éventuel plugin multilingue). Parallèle = le temps total ≈ la requête la
     * plus lente (un rendu), et non leur somme ; chaque appel dispose d'un délai
     * généreux — ce qui supprime les faux time-outs qui, en séquentiel avec un
     * TIMEOUT court, faisaient retomber sur l'URL NON traduite lors des requêtes
     * lourdes (écritures) alors que les lectures passaient. Repli PAR ENTRÉE sur
     * l'URL construite en cas d'échec cURL/HTTP. Ne casse jamais l'appel.
     *
     * Garde-fou (1.8.1) : les redirections ne sont PAS suivies par cURL. Chaque saut est
     * revalidé ici (UrlGuard::assertSameSite : hôte exact du site, http(s) seulement), au plus
     * MAX_HOPS sauts ; une redirection vers un autre hôte (règle de redirection pointant vers une
     * adresse interne ou externe) arrête la résolution et rend l'URL construite. Certificat TLS
     * vérifié : un certificat invalide fait aussi retomber sur l'URL construite.
     *
     * @param  array<string,string> $built code langue => URL construite (SEF brut)
     * @return array<string,string>        code langue => URL canonique (ou construite)
     */
    private function resolvePublicUrls(array $built): array
    {
        $out = $built; // repli par défaut, entrée par entrée

        if (!\function_exists('curl_multi_init')) {
            return $out;
        }

        // code langue => URL à demander au prochain tour (seules les URL du site partent).
        $pending = [];

        foreach ($built as $code => $url) {
            if ($this->isSiteUrl($url)) {
                $pending[$code] = $url;
            }
        }

        for ($hop = 0; $pending !== [] && $hop <= self::MAX_PUBLIC_URL_HOPS; $hop++) {
            $next = [];

            foreach ($this->headInParallel($pending) as $code => $r) {
                if ($r['errno'] !== 0) {
                    continue; // repli
                }

                if ($r['code'] >= 200 && $r['code'] < 300) {
                    $out[$code] = $pending[$code];
                } elseif (\in_array($r['code'], [301, 302, 303, 307, 308], true) && $this->isSiteUrl($r['location'])) {
                    $next[$code] = $r['location'];
                }
                // autre code, ou redirection hors du site → repli sur l'URL construite
            }

            $pending = $next;
        }

        return $out;
    }

    /** URL http(s) sur l'hôte exact du site (règle commune UrlGuard). */
    private function isSiteUrl(string $url): bool
    {
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            return false;
        }

        try {
            UrlGuard::assertSameSite($url);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Requêtes HEAD parallèles SANS suivi de redirection.
     *
     * @param  array<string,string> $urls code => URL
     * @return array<string,array{errno:int, code:int, location:string}>
     */
    private function headInParallel(array $urls): array
    {
        $mh      = curl_multi_init();
        $handles = [];
        $out     = [];

        foreach ($urls as $code => $url) {
            $ch   = curl_init($url);
            $opts = [
                CURLOPT_NOBODY         => true,
                CURLOPT_FOLLOWLOCATION => false, // chaque saut est revalidé par resolvePublicUrls()
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT        => 20,    // large : couvre une TRADUCTION LLM à froid (alias/page) ; parallèle → pas cumulé
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_USERAGENT      => 'SensoMCP-UrlResolver',
            ];

            if (\defined('CURLOPT_PROTOCOLS_STR')) {
                $opts[CURLOPT_PROTOCOLS_STR] = 'http,https';
            } elseif (\defined('CURLPROTO_HTTP')) {
                $opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
            }

            curl_setopt_array($ch, $opts);
            $handles[$code] = $ch;
            curl_multi_add_handle($mh, $ch);
        }

        try {
            do {
                $status = curl_multi_exec($mh, $running);

                if ($running) {
                    curl_multi_select($mh, 1.0);
                }
            } while ($running && $status === CURLM_OK);

            foreach ($handles as $code => $ch) {
                $out[$code] = [
                    'errno'    => curl_errno($ch),
                    'code'     => (int) curl_getinfo($ch, CURLINFO_HTTP_CODE),
                    // Location résolue en URL absolue par cURL, même sans suivi.
                    'location' => (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL),
                ];
                curl_multi_remove_handle($mh, $ch);
                curl_close($ch);
            }
        } catch (\Throwable) {
            // entrées manquantes = repli
        } finally {
            curl_multi_close($mh);
        }

        return $out;
    }

    /**
     * Codes des langues de contenu actives (publiées), hors « toutes langues ».
     *
     * @return list<string>
     */
    private function activeContentLanguages(): array
    {
        if ($this->activeLanguagesCache !== null) {
            return $this->activeLanguagesCache;
        }

        $out = [];

        try {
            // LanguageHelper (J5/J6) : langues de contenu publiées, sans filtre « pack installé »
            // (comportement antérieur conservé). Tri numérique sur `ordering` fait ici :
            // sortObjects() comparerait les chaînes SQL ("10" < "2").
            $langs = array_values(LanguageHelper::getContentLanguages([1], false, null));
            usort($langs, static fn ($x, $y): int => [(int) $x->ordering, (int) $x->lang_id] <=> [(int) $y->ordering, (int) $y->lang_id]);
            $out = array_values(array_filter(
                array_map(static fn ($l): string => (string) $l->lang_code, $langs),
                static fn ($c): bool => $c !== '' && $c !== '*'
            ));
        } catch (\Throwable) {
            // liste vide
        }

        return $this->activeLanguagesCache = $out;
    }

    /** Site multilingue = plugin système « Filtre de langue » actif (lu en base, fiable en contexte API). */
    private function siteIsMultilingual(): bool
    {
        try {
            return Multilanguage::isEnabled();
        } catch (\Throwable) {
            return false;
        }
    }

    /** Code de la langue de contenu par défaut du site. */
    private function defaultContentLanguage(): string
    {
        try {
            return (string) ComponentHelper::getParams('com_languages')->get('site', 'en-GB');
        } catch (\Throwable) {
            return 'en-GB';
        }
    }
}
