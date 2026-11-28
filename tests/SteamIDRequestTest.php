<?php
namespace chx2\Tests;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Steam API calls, sent over real HTTP to tests/fixtures/server.php.
 */
class SteamIDRequestTest extends TestCase {

    // Includes characters that must be encoded in the URL
    const KEY = 'valid key&';

    private static $server;
    private static $host;

    public static function setUpBeforeClass(): void {
        self::$host = self::unusedHost();
        $command = escapeshellarg(PHP_BINARY) . ' -S ' . self::$host . ' '
            . escapeshellarg(__DIR__ . '/fixtures/server.php');
        $isWindows = DIRECTORY_SEPARATOR === '\\';
        $null = $isWindows ? 'NUL' : '/dev/null';
        // exec and bypass_shell make the process PHP itself, so that it can be stopped
        self::$server = proc_open(
            $isWindows ? $command : 'exec ' . $command,
            [['file', $null, 'r'], ['file', $null, 'w'], ['file', $null, 'w']],
            $pipes,
            null,
            null,
            ['bypass_shell' => true]
        );

        for ($i = 0; $i < 50; $i++) {
            if (@file_get_contents('http://' . self::$host . '/ping') === 'pong') {
                return;
            }
            usleep(100000);
        }
        self::tearDownAfterClass();
        throw new RuntimeException('The test server did not start.');
    }

    public static function tearDownAfterClass(): void {
        if (is_resource(self::$server)) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
    }

    /**
     * @dataProvider vanityInputs
     */
    public function testResolvesVanity($input) {
        $id = $this->steamID($input);

        $this->assertTrue($id->resolveVanity());
        $this->assertSame('76561197960287930', $id->toCommunityID());
        $this->assertSame('STEAM_0:0:11101', $id->toSteamID());
        $this->assertSame('22202', $id->toUserID());
    }

    public static function vanityInputs() {
        return [
            'name' => ['xthenew'],
            'url' => ['https://steamcommunity.com/id/xthenew'],
            'url with trailing slash' => ['https://steamcommunity.com/id/xthenew/'],
            'whitespace' => [" xthenew\n"],
        ];
    }

    public function testReturnsFalseForUnknownVanity() {
        $id = $this->steamID('nobody');

        $this->assertFalse($id->resolveVanity());
        $this->assertFalse($id->toAvatar());
        $this->assertSame('nobody', $id->toCommunityID());
    }

    public function testEncodesQueryRegardlessOfIniSeparator() {
        $separator = ini_set('arg_separator.output', '&amp;');
        try {
            $this->assertTrue($this->steamID('xthenew')->resolveVanity());
        } finally {
            ini_set('arg_separator.output', $separator);
        }
    }

    public function testReturnsAvatar() {
        $this->assertSame('https://example.com/avatar.jpg', $this->steamID('76561197960287930')->toAvatar());
        $this->assertSame('https://example.com/avatar.jpg', $this->steamID('xthenew')->toAvatar());
    }

    public function testReturnsFalseForAvatarOfUnknownProfile() {
        $this->assertFalse($this->steamID('76561197960287931')->toAvatar());
        $this->assertFalse($this->steamID('STEAM_0:1:12345678')->toAvatar());
    }

    public function testReturnsAvatarAfterConversion() {
        $id = $this->steamID('76561197960287930');
        $id->toSteamID();

        $this->assertSame('https://example.com/avatar.jpg', $id->toAvatar());
    }

    public function testToArrayResolvesVanity() {
        $this->assertSame([
            'avatar' => 'https://example.com/avatar.jpg',
            'id32' => 'STEAM_0:0:11101',
            'id64' => '76561197960287930',
            'uid' => '22202'
        ], $this->steamID('xthenew')->toArray());
    }

    /**
     * @dataProvider failures
     */
    public function testThrowsWhenRequestFails($input, $key, $code) {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode($code);

        $this->steamID($input, $key)->resolveVanity();
    }

    public static function failures() {
        return [
            'wrong key' => ['xthenew', 'wrong', 403],
            'missing key' => ['xthenew', '', 403],
            'unauthorized key' => ['xthenew', 'unauthorized', 401],
            'redirect is not followed' => ['redirect', self::KEY, 302],
            'rate limited' => ['limited', self::KEY, 429],
            'server error' => ['broken', self::KEY, 503],
            'invalid response' => ['invalid', self::KEY, 200],
            'truncated response' => ['truncated', self::KEY, 200],
        ];
    }

    public function testToAvatarAndToArrayThrowWhenKeyIsRejected() {
        foreach (['toAvatar', 'toArray'] as $method) {
            $code = null;
            try {
                $this->steamID('76561197960287930', 'wrong')->$method();
            } catch (RuntimeException $e) {
                $code = $e->getCode();
            }
            $this->assertSame(403, $code, $method);
        }
    }

    public function testThrowsOnTimeout() {
        $start = microtime(true);
        $code = null;
        try {
            (new LocalSteamID('slow', self::KEY, self::$host, 1))->resolveVanity();
        } catch (RuntimeException $e) {
            $code = $e->getCode();
        }

        $this->assertSame(0, $code);
        $this->assertLessThan(2.5, microtime(true) - $start);
    }

    public function testConnectionFailureDoesNotExposeTheKey() {
        $warnings = [];
        $handler = function ($level, $message) use (&$warnings) {
            $warnings[] = $message;
            return true;
        };
        set_error_handler($handler);
        $exception = null;
        try {
            (new LocalSteamID('xthenew', 'secret', self::unusedHost(), 1))->resolveVanity();
        } catch (RuntimeException $e) {
            $exception = $e;
        } finally {
            // The caller's error handler must be back in place
            $current = set_error_handler(null);
            restore_error_handler();
            restore_error_handler();
        }

        $this->assertNotNull($exception);
        $this->assertSame(0, $exception->getCode());
        $this->assertStringNotContains('secret', $exception->getMessage());
        $this->assertSame([], $warnings);
        $this->assertSame($handler, $current);
    }

    private function steamID($id, $key = self::KEY) {
        return new LocalSteamID($id, $key, self::$host);
    }

    // PHPUnit's own assertion was renamed between the versions needed for PHP 7.1 to 8.x
    private function assertStringNotContains($needle, $haystack) {
        $this->assertFalse(strpos($haystack, $needle), $haystack);
    }

    private static function unusedHost() {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $host = stream_socket_get_name($socket, false);
        fclose($socket);
        return $host;
    }

}
