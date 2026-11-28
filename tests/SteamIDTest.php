<?php
namespace chx2\Tests;

use chx2\SteamID;
use PHPUnit\Framework\TestCase;

/**
 * Conversions, which never use the network.
 */
class SteamIDTest extends TestCase {

    /**
     * @dataProvider equivalentIds
     */
    public function testConvertsEveryFormat($input, $id32, $id64, $uid) {
        $id = new SteamID($input);

        $this->assertSame($id32, $id->toSteamID());
        $this->assertSame($id64, $id->toCommunityID());
        $this->assertSame($uid, (string) $id->toUserID());
    }

    public static function equivalentIds() {
        $even = ['STEAM_0:0:11101', '76561197960287930', '22202'];
        $odd = ['STEAM_0:1:12345678', '76561197984957085', '24691357'];
        // The largest account ID does not fit in a 32-bit integer
        $max = ['STEAM_0:1:2147483647', '76561202255233023', '4294967295'];

        $cases = [];
        foreach (['even' => $even, 'odd' => $odd, 'max' => $max] as $name => $formats) {
            foreach ($formats as $input) {
                $cases[$name . ' from ' . $input] = array_merge([$input], $formats);
            }
        }
        return $cases;
    }

    public function testAcceptsIntegers() {
        $id = new SteamID(22202);

        $this->assertSame('STEAM_0:0:11101', $id->toSteamID());
        $this->assertSame('76561197960287930', $id->toCommunityID());
    }

    public function testConversionsDoNotChangeTheId() {
        $id = new SteamID('76561197960287930');
        $id->toSteamID();

        $this->assertTrue($id->isID64());
        $this->assertSame('STEAM_0:0:11101', $id->toSteamID());
    }

    public function testShiftsIdsBelowTheBase() {
        $id = new SteamID('76561197960265727');

        $this->assertSame('STEAM_0:1:2147483647', $id->toSteamID());
        $this->assertSame('4294967295', $id->toUserID());
    }

    public function testConversionsIgnoreBcmathScale() {
        $scale = ini_get('bcmath.scale');
        bcscale(3);
        try {
            $id = new SteamID('76561197984957085');
            $this->assertSame('STEAM_0:1:12345678', $id->toSteamID());
            $this->assertSame('24691357', $id->toUserID());
            $id = new SteamID('24691357');
            $this->assertSame('76561197984957085', $id->toCommunityID());
        } finally {
            bcscale((int) $scale);
        }
    }

    /**
     * These make bcmath or is_numeric() behave differently between PHP versions.
     *
     * @dataProvider unconvertibleIds
     */
    public function testReturnsUnconvertibleIdsUnchanged($input) {
        $id = new SteamID($input);

        $this->assertSame((string) $input, $id->toSteamID());
        $this->assertSame((string) $input, $id->toCommunityID());
        $this->assertSame((string) $input, $id->toUserID());
    }

    public static function unconvertibleIds() {
        return [
            'null' => [null],
            'empty' => [''],
            'vanity name' => ['xthenew'],
            'exponent' => ['1e5'],
            'decimal' => ['1.5'],
            'negative' => ['-1'],
            'leading space' => [' 123'],
            'trailing space' => ['123 '],
            'trailing newline' => ["123\n"],
            'incomplete STEAM_' => ['STEAM_0:1'],
            'non-numeric STEAM_' => ['STEAM_0:1:abc'],
        ];
    }

    public function testIsID32() {
        $this->assertTrue((new SteamID('STEAM_0:1:12345678'))->isID32());
        $this->assertFalse((new SteamID('STEAM_0:2:12345678'))->isID32());
        $this->assertFalse((new SteamID('76561197960287930'))->isID32());
    }

    public function testIsID64() {
        $this->assertTrue((new SteamID('76561197960287930'))->isID64());
        $this->assertFalse((new SteamID('22202'))->isID64());
        $this->assertFalse((new SteamID('STEAM_0:1:12345678'))->isID64());
    }

    public function testToArrayWorksWithoutAnApiKey() {
        $this->assertSame([
            'avatar' => false,
            'id32' => 'STEAM_0:0:11101',
            'id64' => '76561197960287930',
            'uid' => '22202'
        ], (new SteamID('76561197960287930'))->toArray());
    }

}
