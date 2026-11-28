# Parse-Steam-URL-Class
[![Tests](https://github.com/chx2/Parse-Steam-URL-Class/actions/workflows/tests.yml/badge.svg?branch=master)](https://github.com/chx2/Parse-Steam-URL-Class/actions/workflows/tests.yml)

A single PHP class meant to handle the utility of dealing with the conversion between SteamID formats.

## Why use this?
If you want to parse a steam URL
without importing an entire library to
do so, this is a simple snippet that will return
CommunityID, SteamID, UserID, and Profile Thumbnail as an easy-to-reference array of values.

### Requirements
- PHP 7.1 or newer. Every version from 7.1 to 8.6 is tested.
- The `bcmath`, `json` and `openssl` PHP extensions.
- `allow_url_fopen` turned on (PHP's default) to call the Steam API.

No other packages are needed.

If you wish to use the `resolveVanity()` or `toAvatar()` functions, you will need to input a Steam WebAPI Key.
Learn more @ https://steamcommunity.com/dev

## Install 

You can utilize the source code one of two ways:

1. Use composer in your project folder
```
composer require chx2/steamidparser
```

2. Copy `SteamID.php` from the src/ directory of the repo directly into the location of your choice in your project, and `require` it instead of `vendor/autoload.php`

#### Usage
To use this, you will need to provide an input to convert
as well your SteamWebAPI Key. For example:

```php
require __DIR__ . '/vendor/autoload.php';

use chx2\SteamID;

$id = new SteamID($input,$api_key);
```

So if I were to pass my own custom steam url, https://steamcommunity.com/id/xthenew
through the function, if I want to convert this custom URL to a SteamID, I would do the following:

```php
if ($id->resolveVanity()) {
  $communityid = $id->toCommunityID();
  $steamid = $id->toSteamID();
  $userid = '[U:1:'.$id->toUserID().']';
}
```

#### Errors
`resolveVanity()` and `toAvatar()` return `false` if Steam has no matching profile. If the request itself fails,
they throw a `RuntimeException`, and so does `toArray()` when an API key is set. The exception's code tells you why:

| Code | Reason |
| --- | --- |
| 401 or 403 | Steam rejected the API key. |
| Any other HTTP status, such as 429 or 503 | Steam could not handle the request. |
| 200 | Steam's response was not valid JSON. |
| 0 | The connection failed or timed out. |

```php
try {
  $found = $id->resolveVanity();
} catch (RuntimeException $e) {
  echo $e->getMessage();
}
```

Without an API key, `toArray()` does not contact Steam. It converts the ID and returns `false` for the avatar.

#### Upgrading to 2.0
- Guzzle is no longer installed. If your own code uses it, add it to your project's `composer.json`.
- Failed requests now throw a `RuntimeException`, as described above.
- `isID64()` returns a bool, and `toCommunityID()` and `toSteamID()` always return strings.
- `toSteamID()` no longer changes the stored ID.
- Subclasses can no longer use the `$client` property. Override `request()` instead.

#### Functions List
| Function Name | Returns |
| --- | ---|
| isID32() | Determine if an input ID is in ID32 format. |
| isID64() | Determine if an input ID is in ID64 format. |
| resolveVanity() | Determine if a vanity url is valid. |
| toAvatar() | Return a profile image for the given SteamID. |
| toCommunityID() | Convert the current ID instance to ID64 format. |
| toSteamID() | Convert the current ID instance to ID32 format. |
| toUserID() | Convert the current ID instance to UserID format. |
| toArray() | Convert the current ID instance to an array of all class returned formats. |

#### Running the tests
```
composer install
composer test
```

##### Final note:
This file uses id conversion functions by https://gist.github.com/rannmann
