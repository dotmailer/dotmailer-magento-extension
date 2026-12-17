<?php

// Run with PHP 8+: php -n -d disable_functions=curl_init,curl_setopt,curl_exec,curl_getinfo,curl_errno tests/oauth-callback.php
if (function_exists('curl_exec')) {
    throw new RuntimeException('Run with the cURL functions disabled as shown above.');
}

error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

foreach (array(
    'CURLOPT_URL', 'CURLOPT_RETURNTRANSFER', 'CURLOPT_TIMEOUT',
    'CURLOPT_SSL_VERIFYHOST', 'CURLOPT_SSL_VERIFYPEER', 'CURLOPT_CUSTOMREQUEST',
    'CURLOPT_POST', 'CURLOPT_POSTFIELDS', 'CURLOPT_HTTPHEADER', 'CURLINFO_HTTP_CODE'
) as $index => $constant) {
    if (!defined($constant)) {
        define($constant, $index + 1);
    }
}

if (!function_exists('curl_exec')) {
    function curl_init()
    {
        return true;
    }

    function curl_setopt($handle, $option, $value)
    {
        Mage::$fixture->options[$option] = $value;
        return true;
    }

    function curl_exec($handle)
    {
        return Mage::$fixture->response;
    }

    function curl_getinfo($handle, $option)
    {
        return Mage::$fixture->status;
    }

    function curl_errno($handle)
    {
        return 7;
    }
}

class OAuthCallbackFixture
{
    public $response;
    public $status = 200;
    public $token = 'existing-encrypted-token';
    public $saves = 0;
    public $encryptions = 0;
    public $logs = array();
    public $options = array();
    public $redirect;

    public function getParam($name, $default = null)
    {
        return $name === 'code' ? 'authorization-code' : 1;
    }

    public function load($id)
    {
        return $this;
    }

    public function getId()
    {
        return 1;
    }

    public function getTokenUrl()
    {
        return 'https://oauth.example.test/token';
    }

    public function getUrl($route)
    {
        return $route;
    }

    public function log($message)
    {
        $this->logs[] = $message;
    }

    public function encrypt($token)
    {
        $this->encryptions++;
        return 'encrypted:' . $token;
    }

    public function setRefreshToken($token)
    {
        $this->token = $token;
        return $this;
    }

    public function save()
    {
        $this->saves++;
        return $this;
    }
}

class Mage
{
    public static $fixture;

    public static function getModel($name)
    {
        return self::$fixture;
    }

    public static function helper($name)
    {
        return self::$fixture;
    }

    public static function getBaseUrl($type, $secure)
    {
        return 'https://store.example.test/';
    }

    public static function getStoreConfig($path)
    {
        return 'test-client-value';
    }
}

class Mage_Core_Model_Store
{
    const URL_TYPE_WEB = 'web';
}

class Mage_Core_Controller_Front_Action
{
    public function getRequest()
    {
        return Mage::$fixture;
    }

    protected function _redirectReferer($url)
    {
        Mage::$fixture->redirect = $url;
    }
}

class Dotdigitalgroup_Email_Helper_Config
{
    const XML_PATH_CONNECTOR_CLIENT_ID = 'client_id';
    const XML_PATH_CONNECTOR_CLIENT_SECRET_ID = 'client_secret';
}

define('DS', DIRECTORY_SEPARATOR);
set_include_path(dirname(__DIR__) . '/code' . PATH_SEPARATOR . get_include_path());
require 'Dotdigitalgroup/Email/controllers/EmailController.php';

$cases = array(
    'transport failure' => array(false, 0, null),
    'HTTP failure with token' => array('{"refresh_token":"new-token"}', 500, null),
    'HTTP redirect with token' => array('{"refresh_token":"new-token"}', 302, null),
    'OAuth error' => array('{"error":"invalid_grant"}', 200, null),
    'error with token' => array('{"error":"invalid_grant","refresh_token":"new-token"}', 200, null),
    'null error with token' => array('{"error":null,"refresh_token":"new-token"}', 200, null),
    'malformed JSON' => array('{', 200, null),
    'JSON null' => array('null', 200, null),
    'JSON scalar' => array('"new-token"', 200, null),
    'JSON array' => array('[{"refresh_token":"new-token"}]', 200, null),
    'missing token' => array('{}', 200, null),
    'null token' => array('{"refresh_token":null}', 200, null),
    'empty token' => array('{"refresh_token":""}', 200, null),
    'whitespace token' => array('{"refresh_token":"  "}', 200, null),
    'numeric token' => array('{"refresh_token":123}', 200, null),
    'boolean token' => array('{"refresh_token":true}', 200, null),
    'array token' => array('{"refresh_token":[]}', 200, null),
    'object token' => array('{"refresh_token":{}}', 200, null),
    'successful exchange' => array('{"refresh_token":"new-token"}', 200, 'new-token')
);

foreach ($cases as $name => $case) {
    $fixture = new OAuthCallbackFixture();
    $fixture->response = $case[0];
    $fixture->status = $case[1];
    Mage::$fixture = $fixture;
    $controller = new Dotdigitalgroup_Email_EmailController();
    $controller->callbackAction();

    $success = $case[2] !== null;
    $expectedToken = $success ? 'encrypted:' . $case[2] : 'existing-encrypted-token';
    if ($fixture->token !== $expectedToken
        || $fixture->saves !== ($success ? 1 : 0)
        || $fixture->encryptions !== ($success ? 1 : 0)
        || count($fixture->logs) !== ($success ? 0 : 1)
        || $fixture->redirect !== 'adminhtml/email_studio/index'
        || $fixture->options[CURLOPT_POST] !== true
    ) {
        throw new RuntimeException('Failed: ' . $name);
    }
}

echo count($cases) . " OAuth callback regression cases passed.\n";
