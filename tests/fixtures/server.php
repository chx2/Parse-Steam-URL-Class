<?php
/**
 * A stand-in for the Steam Web API, run with PHP's built-in web server.
 * The vanity name selects which response is returned.
 */
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$key = isset($_GET['key']) ? $_GET['key'] : '';

if ($path === '/ping') {
    echo 'pong';
    return true;
}

if ($key !== 'valid key&') {
    http_response_code($key === 'unauthorized' ? 401 : 403);
    echo '<html><body>Forbidden</body></html>';
    return true;
}

if ($path === '/ISteamUser/ResolveVanityURL/v0001/') {
    switch ($_GET['vanityurl']) {
        case 'xthenew':
            echo '{"response":{"steamid":"76561197960287930","success":1}}';
            break;
        case 'redirect':
            header('Location: /ping', true, 302);
            break;
        case 'limited':
            http_response_code(429);
            break;
        case 'broken':
            http_response_code(503);
            break;
        case 'invalid':
            echo '<html></html>';
            break;
        case 'truncated':
            echo '{"response":{"steamid":"765';
            break;
        case 'slow':
            sleep(3);
            echo '{"response":{"steamid":"76561197960287930","success":1}}';
            break;
        default:
            echo '{"response":{"success":42,"message":"No match"}}';
    }
    return true;
}

if ($path === '/ISteamUser/GetPlayerSummaries/v0002/') {
    if ($_GET['steamids'] === '76561197960287930') {
        echo '{"response":{"players":[{"avatarfull":"https://example.com/avatar.jpg"}]}}';
    } else {
        echo '{"response":{"players":[]}}';
    }
    return true;
}

http_response_code(404);
return true;
