<?php
/**
 * Parse-Steam-URL-Class
 *
 * A single PHP class meant to handle the utility of dealing with the conversion between SteamID formats.
 *
 * If you're simply wanting to parse a steam URL without wanting to import an entire library to do so,
 * this is a simple snippet that will return CommunityID, SteamID, and UserID as an easy to reference array of values.
 *
 * If you wish to use the resolveVanity() or toAvatar() functions, you will need to input a Steam WebAPI Key.
 * Learn more @ https://steamcommunity.com/dev
 *
 * This file uses id conversion functions by https://gist.github.com/rannmann
 */
namespace chx2;

use RuntimeException;

class SteamID {

    protected $id;
    protected $key;
    protected $apiUrl = 'https://api.steampowered.com/ISteamUser';
    protected $timeout = 5;

    public function __construct($id,$api_key = '') {
        $this->id = (string) $id;
        $this->key = (string) $api_key;
    }

    /**
     * isID32
     *
     * Determine if an input ID is in ID32 format.
     * @return bool
     */
    public function isID32() {
        return boolval(preg_match('/^STEAM_0:[01]:[0-9]{8,9}$/', $this->id));
    }

    /**
     * isID64
     *
     * Determine if an input ID is in ID64 format.
     *
     * @return bool
     */
    public function isID64() {
        return boolval(preg_match('/7656119[0-9]{10}/i', $this->id));
    }

    /**
     * resolveVanity
     *
     * Determine if a vanity url is valid.
     * @return bool
     * @throws RuntimeException If the Steam API request fails. See request().
     */
    public function resolveVanity() {
        $data = $this->request('/ResolveVanityURL/v0001/', [
            'key' => $this->key,
            'vanityurl' => $this->cleanOutput($this->id)
        ]);
        if (isset($data['response']['success'], $data['response']['steamid']) && $data['response']['success'] === 1) {
            $this->id = (string) $data['response']['steamid'];
            return true;
        }
        return false;
    }

    /**
     * toAvatar
     *
     * Return a profile image for the given SteamID, or false if there is no such profile.
     * @return string|false
     * @throws RuntimeException If the Steam API request fails. See request().
     */
    public function toAvatar() {
        if ($this->isID32() || $this->isID64() || $this->resolveVanity()) {
            $data = $this->request('/GetPlayerSummaries/v0002/', [
                'key' => $this->key,
                'steamids' => $this->toCommunityID()
            ]);
            if (isset($data['response']['players'][0]['avatarfull'])) {
                return $data['response']['players'][0]['avatarfull'];
            }
        }
        return false;
    }

    /**
     * toCommunityID
     *
     * Convert the current ID instance to ID64 format.
     * @return string
     */
    public function toCommunityID() {
        if ($this->isSteamFormat()) {
            $parts = explode(':', $this->id);
            return bcadd(bcadd(bcmul($parts[2], '2', 0), '76561197960265728', 0), $parts[1], 0);
        } elseif ($this->isNumericFormat() && strlen($this->id) < 16) {
            return bcadd($this->id, '76561197960265728', 0);
        } else {
            return $this->id;
        }
    }

    /**
     * toSteamID
     *
     * Convert the current ID instance to ID32 format.
     * @return string
     */
    public function toSteamID() {
        if (!$this->isNumericFormat()) {
            return $this->id;
        }
        $uid = strlen($this->id) >= 16 ? $this->subtractBase($this->id) : $this->id;
        // bcmod() uses the global scale since PHP 7.2, but cannot be given one in PHP 7.1
        return 'STEAM_0:' . (substr($uid, -1) % 2) . ':' . bcdiv($uid, '2', 0);
    }

    /**
     * toUserID
     *
     * Convert the current ID instance to UserID format.
     * @return int|string
     */
    public function toUserID() {
        if ($this->isSteamFormat()) {
            $split = explode(':', $this->id);
            return $split[2] * 2 + $split[1];
        } elseif ($this->isNumericFormat() && strpos($this->id, '765') === 0 && strlen($this->id) > 15) {
            return $this->subtractBase($this->id);
        } else {
            return $this->id;
        }
    }

    /**
     * toArray
     *
     * Convert the current ID instance to an array of all class returned formats.
     * Without an API key no request is made, and the avatar is false.
     * @return array
     * @throws RuntimeException If the Steam API request fails. See request().
     */
    public function toArray() {
        return [
            'avatar'    => $this->key === '' ? false : $this->toAvatar(),
            'id32'      => $this->toSteamID(),
            'id64'      => $this->toCommunityID(),
            'uid'       => $this->toUserID()
        ];
    }

    /**
     * request
     *
     * Send a GET request to the Steam Web API and decode its JSON response.
     * @param string $path
     * @param array $query
     * @return array
     * @throws RuntimeException The code is the HTTP status (401 or 403 for a rejected API key),
     *                          or 0 if no complete response was received.
     */
    protected function request($path, array $query) {
        // Pass the separator explicitly, as the default depends on php.ini
        $url = $this->apiUrl . $path . '?' . http_build_query($query, '', '&');
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => $this->timeout,
                'follow_location' => 0,
                'ignore_errors' => true
            ]
        ]);

        // PHP's own warnings contain the full URL, so keep the API key out of logs and error handlers
        set_error_handler(function () {
            return true;
        });
        try {
            $stream = fopen($url, 'r', false, $context);
            if ($stream === false) {
                throw new RuntimeException('Could not connect to the Steam API.');
            }
            $body = stream_get_contents($stream);
            // Read headers from the stream, as $http_response_header is deprecated since PHP 8.5
            $meta = stream_get_meta_data($stream);
            fclose($stream);
        } finally {
            restore_error_handler();
        }

        if ($body === false || $meta['timed_out']) {
            throw new RuntimeException('The Steam API response timed out or could not be read.');
        }

        $status = 0;
        if (isset($meta['wrapper_data'][0]) && preg_match('/^HTTP\/\S+\s+([0-9]{3})/', $meta['wrapper_data'][0], $match)) {
            $status = (int) $match[1];
        }
        if ($status === 401 || $status === 403) {
            throw new RuntimeException('The Steam API rejected the API key (HTTP ' . $status . ').', $status);
        }
        if ($status !== 200) {
            throw new RuntimeException('The Steam API request failed (HTTP ' . $status . ').', $status);
        }

        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw new RuntimeException('The Steam API returned an invalid response.', $status);
        }
        return $data;
    }

    /**
     * isSteamFormat
     *
     * Determine if the current ID is in STEAM_X:Y:Z format and safe to convert.
     * @return bool
     */
    private function isSteamFormat() {
        return boolval(preg_match('/^STEAM_[0-9]:[01]:[0-9]+\z/', $this->id));
    }

    /**
     * isNumericFormat
     *
     * Determine if the current ID only has digits. is_numeric() differs between PHP versions,
     * and accepts values such as "1e5" which bcmath rejects.
     * @return bool
     */
    private function isNumericFormat() {
        return boolval(preg_match('/^[0-9]+\z/', $this->id));
    }

    /**
     * subtractBase
     *
     * Convert an ID64 value to a UserID.
     * @param string $id
     * @return string
     */
    private function subtractBase($id) {
        $uid = bcsub($id, '76561197960265728', 0);
        //If subtraction goes negative, shift value up
        return bccomp($uid, '0', 0) < 0 ? bcadd($uid, '4294967296', 0) : $uid;
    }

    /**
     * cleanOutput
     *
     * Remove trailing slashes, whitespace, and profile url segments from input.
     * @param $input
     * @return string|string[]|null
     */
    private function cleanOutput($input) {
        $inputNoProfileURL = str_replace('https://steamcommunity.com/id/', '', $input);
        $inputNoTrailingSlash = str_replace('/', '', $inputNoProfileURL);
        $inputNoWhitespace = preg_replace('/\s/', '', $inputNoTrailingSlash);
        return $inputNoWhitespace;
    }

}
