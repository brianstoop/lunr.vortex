<?php

/**
 * This file contains the FCMDispatcherLazyOAuthTokenTest class.
 *
 * SPDX-FileCopyrightText: Copyright 2026 Move Agency Group B.V., Zwolle, The Netherlands
 * SPDX-License-Identifier: MIT
 */

namespace Lunr\Vortex\FCM\Tests;

use WpOrg\Requests\Exception as RequestsException;
use WpOrg\Requests\Response;

/**
 * This class contains tests for fetching the OAuth token when push() needs it.
 *
 * @covers Lunr\Vortex\FCM\FCMDispatcher
 */
class FCMDispatcherLazyOAuthTokenTest extends FCMDispatcherTestCase
{

    /**
     * Configure the dispatcher with a project id and credentials.
     *
     * @return void
     */
    private function setCredentials(): void
    {
        $key = openssl_pkey_new([ 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA ]);

        openssl_pkey_export($key, $privateKey);

        $this->class->set_project_id('fcm-project')
                    ->set_client_email('email_client')
                    ->set_private_key($privateKey);

        $this->payload->shouldReceive('is_broadcast')->andReturn(FALSE);
        $this->payload->shouldReceive('set_token')->andReturnSelf();
        $this->payload->shouldReceive('get_json_payload')->andReturn('{}');

        $this->logger->shouldReceive('warning');
    }

    /**
     * Test that push() fetches the token on first use only.
     *
     * @covers Lunr\Vortex\FCM\FCMDispatcher::push
     */
    public function testPushFetchesOAuthTokenOnce(): void
    {
        $this->setCredentials();

        $response       = new Response();
        $response->body = '{"access_token":"oauth_token1"}';

        $urls = [];

        $this->http->expects($this->exactly(3))
                   ->method('post')
                   ->willReturnCallback(function (string $url) use (&$urls, $response) {
                       $urls[] = $url;

                       return $response;
                   });

        $endpoints = [ 'endpoint' ];

        $this->class->push($this->payload, $endpoints);
        $this->class->push($this->payload, $endpoints);

        $send = 'https://fcm.googleapis.com/v1/projects/fcm-project/messages:send';

        $this->assertSame([ 'https://oauth2.googleapis.com/token', $send, $send ], $urls);
        $this->assertPropertyEquals('oauthTokenIsSet', TRUE);
    }

    /**
     * Test that push() does not fetch a token when one was set already.
     *
     * @covers Lunr\Vortex\FCM\FCMDispatcher::push
     */
    public function testPushDoesNotFetchWhenOAuthTokenWasSet(): void
    {
        $this->setCredentials();

        $this->class->set_oauth_token('token');

        $this->http->expects($this->once())
                   ->method('post')
                   ->with('https://fcm.googleapis.com/v1/projects/fcm-project/messages:send')
                   ->willReturn(new Response());

        $endpoints = [ 'endpoint' ];

        $this->class->push($this->payload, $endpoints);
    }

    /**
     * Test that a failed token request leaves the token unset and sends nothing.
     *
     * @covers Lunr\Vortex\FCM\FCMDispatcher::push
     */
    public function testPushWhenFetchingOAuthTokenFails(): void
    {
        $this->setCredentials();

        $this->http->expects($this->once())
                   ->method('post')
                   ->willThrowException(new RequestsException('cURL error 10: Request error', 'curlerror', NULL));

        $endpoints = [ 'endpoint' ];

        $this->class->push($this->payload, $endpoints);

        $this->assertPropertyEquals('oauthTokenIsSet', FALSE);
    }

}

?>
