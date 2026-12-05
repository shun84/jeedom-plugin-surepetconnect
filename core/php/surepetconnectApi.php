<?php
/*
 * Plugin Sure Petcare pour Jeedom
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * API cloud de l'application Sure Petcare (non documentée, comme surepy et Home Assistant) :
 * https://app.api.surehub.io/api, jeton « Bearer » obtenu avec l'e-mail et le mot de passe du compte.
 * Chaque réponse est contrôlée (code HTTP, JSON) : une erreur lève une exception.
 */
class surepetconnectApi
{
    const URL = 'https://app.api.surehub.io/api';
    const TIMEOUT = 20;

    private $_email;
    private $_password;
    private $_clientId;
    private $_token;
    private $_onToken;
    private $_url;

    /**
     * $_onToken(string) : appelé à chaque nouveau jeton, pour le garder (une connexion par jeton, pas par appel).
     * $_url ne change que pour les tests (configuration cachée « apiurl »).
     */
    public function __construct($_email, $_password, $_clientId, $_token, callable $_onToken, $_url = '')
    {
        $this->_email = trim((string) $_email);
        $this->_password = (string) $_password;
        $this->_clientId = (string) $_clientId;
        $this->_token = (string) $_token;
        $this->_onToken = $_onToken;
        $this->_url = $_url !== '' ? rtrim($_url, '/') : self::URL;
    }

    /** Foyers, appareils (avec état et réglages) et animaux (avec position et dernières actions). */
    public function start(): array
    {
        $json = $this->request('GET', '/me/start');
        if (!isset($json['data']) || !is_array($json['data'])) {
            throw new Exception(__('Réponse inattendue de Sure Petcare', __FILE__));
        }
        return $json['data'];
    }

    /** Derniers événements d'un foyer (25 par page) : niveaux d'eau de la Felaqua. */
    public function timeline(int $_householdId): array
    {
        $json = $this->request('GET', '/timeline/household/' . $_householdId . '?page=1');
        return isset($json['data']) && is_array($json['data']) ? $json['data'] : array();
    }

    /** Verrouillage d'une chatière : 0 ouverte, 1 sortie bloquée, 2 entrée bloquée, 3 fermée. */
    public function setLock(int $_deviceId, int $_mode): void
    {
        if (!in_array($_mode, array(0, 1, 2, 3), true)) {
            throw new Exception(__('Mode de verrouillage inconnu', __FILE__));
        }
        $json = $this->request('PUT', '/device/' . $_deviceId . '/control', array('locking' => $_mode));
        if (!isset($json['data']['locking']) || (int) $json['data']['locking'] !== $_mode) {
            throw new Exception(__('Sure Petcare n\'a pas confirmé le verrouillage', __FILE__));
        }
    }

    /** Position d'un animal : 1 à l'intérieur, 2 à l'extérieur. */
    public function setPosition(int $_petId, int $_where): void
    {
        if (!in_array($_where, array(1, 2), true)) {
            throw new Exception(__('Position inconnue', __FILE__));
        }
        $json = $this->request('POST', '/pet/' . $_petId . '/position', array('where' => $_where, 'since' => gmdate('Y-m-d H:i:s')));
        if (!isset($json['data']['where']) || (int) $json['data']['where'] !== $_where) {
            throw new Exception(__('Sure Petcare n\'a pas confirmé la position', __FILE__));
        }
    }

    /** Nouveau jeton avec l'e-mail et le mot de passe. */
    public function login(): void
    {
        if ($this->_email === '' || $this->_password === '') {
            throw new Exception(__('E-mail ou mot de passe Sure Petcare manquant (configuration du plugin)', __FILE__));
        }
        list($code, $json) = $this->send('POST', '/auth/login', array(
            'email_address' => $this->_email,
            'password' => $this->_password,
            'device_id' => $this->_clientId
        ), false);
        if ($code == 401 || $code == 403) {
            throw new surepetconnectAuthException(__('Identifiants Sure Petcare refusés', __FILE__) . ' (HTTP ' . $code . ')');
        }
        self::check($code, $json);
        if (!isset($json['data']['token']) || !is_string($json['data']['token']) || $json['data']['token'] === '') {
            throw new Exception(__('Sure Petcare n\'a pas renvoyé de jeton', __FILE__));
        }
        $this->_token = $json['data']['token'];
        call_user_func($this->_onToken, $this->_token);
    }

    /** Appel authentifié ; jeton expiré (401) : nouvelle connexion puis un seul nouvel essai. */
    private function request(string $_method, string $_path, ?array $_body = null): array
    {
        if ($this->_token === '') {
            $this->login();
        }
        list($code, $json) = $this->send($_method, $_path, $_body, true);
        if ($code == 401) {
            $this->_token = '';
            call_user_func($this->_onToken, '');
            $this->login();
            list($code, $json) = $this->send($_method, $_path, $_body, true);
        }
        self::check($code, $json);
        return $json;
    }

    private static function check(int $_code, $_json): void
    {
        if ($_code == 401 || $_code == 403) {
            throw new Exception(__('Accès refusé par Sure Petcare', __FILE__) . ' (HTTP ' . $_code . ')');
        }
        if ($_code == 429) {
            throw new Exception(__('Trop de requêtes vers Sure Petcare : espacer les lectures', __FILE__));
        }
        if ($_code < 200 || $_code >= 300) {
            $message = is_array($_json) && isset($_json['error']['message']) && is_string($_json['error']['message']) ? ' : ' . $_json['error']['message'] : '';
            throw new Exception(__('Erreur de l\'API Sure Petcare', __FILE__) . ' (HTTP ' . $_code . ')' . $message);
        }
        if (!is_array($_json)) {
            throw new Exception(__('Réponse illisible de l\'API Sure Petcare', __FILE__));
        }
    }

    /** Retour : [code HTTP, JSON décodé ou null]. */
    private function send(string $_method, string $_path, ?array $_body, bool $_auth): array
    {
        $headers = array(
            'Content-Type: application/json',
            'Accept: application/json',
            'X-Device-Id: ' . $this->_clientId,
            'User-Agent: Jeedom surepetconnect'
        );
        if ($_auth) {
            $headers[] = 'Authorization: Bearer ' . $this->_token;
        }
        $curl = curl_init($this->_url . $_path);
        $options = array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => self::TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_CUSTOMREQUEST => $_method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_ENCODING => ''
        );
        if ($_body !== null) {
            $options[CURLOPT_POSTFIELDS] = json_encode($_body);
        }
        curl_setopt_array($curl, $options);
        $raw = curl_exec($curl);
        $code = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        if ($raw === false) {
            throw new Exception(__('API Sure Petcare injoignable', __FILE__) . ' : ' . $error);
        }
        return array($code, json_decode((string) $raw, true));
    }
}

/** Identifiants refusés : la connexion n'est plus retentée avant un délai (risque de blocage du compte). */
class surepetconnectAuthException extends Exception
{
}
