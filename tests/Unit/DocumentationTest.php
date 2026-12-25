<?php

namespace K4T\Docs\Tests\Unit;

use Bitrix\Main\Config\Configuration;
use Bitrix\Main\HttpRequest;
use K4T\Docs\Http\Documentation;
use PHPUnit\Framework\TestCase;

class DocumentationTest extends TestCase
{
	protected function setUp(): void
	{
		Configuration::resetAll();
		$_SERVER['REQUEST_URI'] = '/docs/';
		global $USER;
		$USER = new FakeUser([1]);
	}

	public function testBuildJsonSpecUrlNormalizesRoute(): void
	{
		$method = new \ReflectionMethod(Documentation::class, 'buildJsonSpecUrl');

		$cases = [
			'/api/docs/'     => '/api/docs.json',
			'/api/docs'      => '/api/docs.json',
			'/api/docs.json' => '/api/docs.json',
			'/'              => '/docs.json',
		];

		foreach ($cases as $uri => $expected) {
			$request = new HttpRequest(false, 'example.com', '127.0.0.1', $uri);
			$this->assertSame($expected, $method->invoke(null, $request));
		}
	}

	public function testInlineJsonCannotBreakOutOfScript(): void
	{
		$method = new \ReflectionMethod(Documentation::class, 'escapeJsonForInlineScript');
		$json   = '{"title":"</SCRIPT><!--<script>"}';

		$escaped = $method->invoke(null, $json);
		$this->assertStringNotContainsString('<', $escaped);
		$this->assertSame(json_decode($json, true), json_decode($escaped, true));
	}

	public function testJsonReturns404WhenDocsDisabled(): void
	{
		Configuration::setValue('k4t.docs', 'swagger_settings', [
			'enabled' => false,
		]);

		$response = Documentation::json(new HttpRequest());
		$this->assertSame('404 Not Found', $response->status);
		$this->assertSame('API documentation is disabled', $response->data['error']);
	}

	public function testJsonReturns403WhenGroupDenied(): void
	{
		global $USER;
		$USER = new FakeUser([2]);

		Configuration::setValue('k4t.docs', 'swagger_settings', [
			'enabled'        => true,
			'allowed_groups' => [1],
			'allowed_ips'    => [],
		]);

		$response = Documentation::json(new HttpRequest());
		$this->assertSame('403 Forbidden', $response->status);
		$this->assertSame('Access denied', $response->data['error']);
	}

	public function testProjectSettingsOverrideModuleSettings(): void
	{
		Configuration::setValue('k4t.docs', 'swagger_settings', [
			'allowed_groups' => [1],
			'debug_headers_enabled' => true,
		]);
		Configuration::getInstance()->set('swagger_settings', ['allowed_groups' => [2]]);

		$response = Documentation::json(new HttpRequest());
		$this->assertSame('403 Forbidden', $response->status);
		$this->assertSame('json-error', $response->headers['X-K4T-Docs-Source']);
	}

	public function testJsonReturns500AndLogsWhenSettingsInvalid(): void
	{
		Configuration::setValue('k4t.docs', 'swagger_settings', [
			'cache_ttl' => 'invalid',
		]);

		$log         = tempnam(sys_get_temp_dir(), 'k4t');
		$previousLog = ini_set('error_log', $log);

		try {
			$response = Documentation::json(new HttpRequest(requestUri: '/docs.json?cache_reset_token=legacy-secret'));
			$logged   = (string)file_get_contents($log);
		} finally {
			ini_set('error_log', (string)$previousLog);
			unlink($log);
		}

		$this->assertSame('500 Internal Server Error', $response->status);
		$this->assertSame('Invalid swagger_settings configuration', $response->data['error']);
		$this->assertStringContainsString('swagger_settings.cache_ttl', $logged);
		$this->assertStringContainsString('"request_uri":"/docs.json"', $logged);
		$this->assertStringNotContainsString('legacy-secret', $logged);
	}

	public function testDebugHeadersAreAddedWhenEnabled(): void
	{
		Configuration::setValue('k4t.docs', 'swagger_settings', [
			'enabled'               => false,
			'debug_headers_enabled' => true,
		]);

		$response = Documentation::json(new HttpRequest());
		$this->assertSame('OFF', $response->headers['X-K4T-Docs-Cache'] ?? null);
		$this->assertSame('json-error', $response->headers['X-K4T-Docs-Source'] ?? null);
		$this->assertArrayHasKey('X-K4T-Docs-Gen-Time', $response->headers);
		$this->assertSame('OFF', $response->headers['X-K4T-Docs-Cache-Reset'] ?? null);
	}

	public function testJsonReturns403WhenCacheResetDenied(): void
	{
		Configuration::setValue('k4t.docs', 'swagger_settings', [
			'enabled'               => true,
			'cache_reset_enabled'   => true,
			'cache_reset_token'     => 'secret',
			'debug_headers_enabled' => true,
		]);

		$response = Documentation::resetCache(new HttpRequest(requestUri: '/docs.json?cache_reset_token=secret', method: 'POST'));
		$this->assertSame('403 Forbidden', $response->status);
		$this->assertSame('Cache reset is not allowed', $response->data['error']);
		$this->assertSame('DENIED', $response->headers['X-K4T-Docs-Cache-Reset'] ?? null);
	}

	public function testCacheResetRejectsGet(): void
	{
		$response = Documentation::resetCache(new HttpRequest());
		$this->assertSame('405 Method Not Allowed', $response->status);
		$this->assertSame('POST', $response->headers['Allow']);
	}
}

class FakeUser
{
	/** @param list<int> $groups */
	public function __construct(private readonly array $groups)
	{
	}

	/** @return list<int> */
	public function GetUserGroupArray(): array
	{
		return $this->groups;
	}
}
