<?php
namespace chx2\Tests;

use chx2\SteamID;

/**
 * Sends requests to a local server instead of Steam.
 */
class LocalSteamID extends SteamID {

    public function __construct($id, $api_key, $host, $timeout = 5) {
        parent::__construct($id, $api_key);
        $this->apiUrl = 'http://' . $host . '/ISteamUser';
        $this->timeout = $timeout;
    }

}
