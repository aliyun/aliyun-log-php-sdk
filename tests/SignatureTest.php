<?php

use PHPUnit\Framework\TestCase;

require_once realpath(dirname(__FILE__) . '/../Log_Autoload.php');

class CapturingClient extends Aliyun_Log_Client {
    public $captured = null;

    protected function getHttpResponse($method, $url, $body, $headers) {
        $this->captured = array(
            'method' => $method,
            'url' => $url,
            'body' => $body,
            'headers' => $headers,
        );
        return array(
            200,
            array('x-log-requestid' => 'test-request-id'),
            '{"count":0,"total":0,"logstores":[]}'
        );
    }
}

class SignatureTest extends TestCase {
    public function testHmacSha256() {
        $sig = Aliyun_Log_Util::hmacSHA256(
            "GET\n\n\nMon, 09 Nov 2015 06:11:16 GMT\nx-log-apiversion:0.6.0\nx-log-signaturemethod:hmac-sha256\n/logstores?logstoreName=&offset=0&size=1000",
            '4fdO2fTDDnZPU/L7CHNdemB2Nsk='
        );
        $this->assertEquals('PcbSNtRUtZbXxfeUK21ArSFl+f5NobFv5D/88uboesM=', $sig);
    }

    public function testGetRequestAuthorizationUsesSha256() {
        $headers = array(
            'Date' => 'Mon, 09 Nov 2015 06:11:16 GMT',
            'x-log-apiversion' => '0.6.0',
            'x-log-signaturemethod' => 'hmac-sha256',
        );
        $params = array(
            'logstoreName' => '',
            'offset' => '0',
            'size' => '1000',
        );
        $sig = Aliyun_Log_Util::getRequestAuthorization(
            'GET',
            '/logstores',
            '4fdO2fTDDnZPU/L7CHNdemB2Nsk=',
            '',
            $params,
            $headers
        );
        $this->assertEquals('PcbSNtRUtZbXxfeUK21ArSFl+f5NobFv5D/88uboesM=', $sig);
    }

    public function testClientSendsHmacSha256HeaderAndLogAuth() {
        $client = new CapturingClient(
            'cn-hangzhou.log.aliyuncs.com',
            'bq2sjzesjmo86kq35behupbq',
            '4fdO2fTDDnZPU/L7CHNdemB2Nsk=',
            'test-sts-token'
        );
        $request = new Aliyun_Log_Models_ListLogstoresRequest('test-project');
        $client->listLogstores($request);

        $this->assertNotNull($client->captured);
        $headers = $client->captured['headers'];
        $this->assertEquals('hmac-sha256', $headers['x-log-signaturemethod']);
        $this->assertEquals('test-sts-token', $headers['x-acs-security-token']);
        $this->assertStringStartsWith('LOG bq2sjzesjmo86kq35behupbq:', $headers['Authorization']);

        $expectedWithParams = Aliyun_Log_Util::getRequestAuthorization(
            $client->captured['method'],
            '/logstores',
            '4fdO2fTDDnZPU/L7CHNdemB2Nsk=',
            'test-sts-token',
            array(),
            $headers
        );
        $this->assertEquals('LOG bq2sjzesjmo86kq35behupbq:' . $expectedWithParams, $headers['Authorization']);
    }
}
