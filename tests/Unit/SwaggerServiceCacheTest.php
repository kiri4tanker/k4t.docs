<?php

namespace K4T\Docs\Tests\Unit;

use Bitrix\Main\Application;
use Bitrix\Main\Config\Configuration;
use Bitrix\Main\HttpRequest;
use Bitrix\Main\Loader;
use Bitrix\Main\ManagedCacheMock;
use Bitrix\Main\ModuleManager;
use K4T\Docs\Http\Documentation;
use K4T\Docs\Services\SwaggerService;
use PHPUnit\Framework\TestCase;

class SwaggerServiceCacheTest extends TestCase
{
	private string $tmpDir;

	protected function setUp(): void
	{
		Configuration::resetAll();
		Application::getInstance()->setManagedCache(new ManagedCacheMock());
		$this->tmpDir = rtrim(sys_get_temp_dir(), '/') . '/k4t_docs_' . uniqid('', true);
		mkdir($this->tmpDir, 0777, true);
		Loader::setModulesPath($this->tmpDir);
	}

	protected function tearDown(): void
	{
		$this->removeDir($this->tmpDir);
	}

	public function testGenerateJsonUsesMissThenHit(): void
	{
		$moduleId = 'test.api';
		$this->createFixtureModule($moduleId);
		$this->setSwaggerSettings([
			'include_modules' => [$moduleId],
			'include_dirs'    => ['routes'],
			'cache_enabled'   => true,
			'cache_ttl'       => 3600,
			'cache_revision'  => '1',
		]);

		$request = new HttpRequest(false, 'example.com', '127.0.0.1', '/api/docs.json');

		$first = SwaggerService::generateJson($request);
		$this->assertSame('MISS', $first['cache_status']);
		$this->assertStringContainsString('"/ping"', $first['json']);

		$second = SwaggerService::generateJson($request);
		$this->assertSame('HIT', $second['cache_status']);
		$this->assertSame($first['json'], $second['json']);
		$this->assertJsonStringEqualsJsonString($first['json'], SwaggerService::generate($request)->toJson());

		$response = Documentation::json($request);
		$this->assertSame('application/json; charset=UTF-8', $response->headers['Content-Type']);
		$this->assertSame($first['json'], $response->content);
	}

	public function testFinderScansBitrixModulesOnlyWhenListed(): void
	{
		$local = $this->tmpDir . '/local/modules';
		$bitrix = $this->tmpDir . '/bitrix/modules';
		mkdir($local . '/local.api/routes', 0777, true);
		mkdir($bitrix . '/bitrix.api/routes', 0777, true);
		Loader::setModulesPath($local, $bitrix);
		ModuleManager::setInstalledModules(['local.api' => [], 'bitrix.api' => [], 'missing.api' => []]);
		$this->setSwaggerSettings(['include_dirs' => ['routes']]);

		$this->assertSame(
			[$local . '/local.api/routes'],
			$this->invokePrivateStatic(SwaggerService::class, 'prepareFinder', [SwaggerService::getSettings()]),
		);

		$this->setSwaggerSettings(['include_dirs' => ['routes'], 'include_modules' => ['local.api', 'bitrix.api']]);

		$this->assertSame(
			[$local . '/local.api/routes', $bitrix . '/bitrix.api/routes'],
			$this->invokePrivateStatic(SwaggerService::class, 'prepareFinder', [SwaggerService::getSettings()]),
		);
	}

	public function testCacheRevisionForcesMiss(): void
	{
		$moduleId = 'test.api';
		$this->createFixtureModule($moduleId);
		$this->setSwaggerSettings([
			'include_modules' => [$moduleId],
			'include_dirs'    => ['routes'],
			'cache_enabled'   => true,
			'cache_ttl'       => 3600,
			'cache_revision'  => '1',
		]);

		$request = new HttpRequest(false, 'example.com', '127.0.0.1', '/api/docs.json');

		$this->assertSame('MISS', SwaggerService::generateJson($request)['cache_status']);
		$this->assertSame('HIT', SwaggerService::generateJson($request)['cache_status']);

		$this->setSwaggerSettings([
			'include_modules' => [$moduleId],
			'include_dirs'    => ['routes'],
			'cache_enabled'   => true,
			'cache_ttl'       => 3600,
			'cache_revision'  => '2',
		]);

		$this->assertSame('MISS', SwaggerService::generateJson($request)['cache_status']);
	}

	public function testZeroTtlDisablesCache(): void
	{
		$moduleId = 'test.api';
		$this->createFixtureModule($moduleId);
		$this->setSwaggerSettings(['include_modules' => [$moduleId], 'cache_ttl' => 0]);

		$request = new HttpRequest(false, 'example.com', '127.0.0.1', '/api/docs.json');

		$this->assertSame('OFF', SwaggerService::generateJson($request)['cache_status']);
		$this->assertSame('OFF', SwaggerService::generateJson($request)['cache_status']);
	}

	public function testCacheStoresJsonString(): void
	{
		$moduleId = 'test.api';
		$this->createFixtureModule($moduleId);
		$this->setSwaggerSettings([
			'include_modules' => [$moduleId],
			'include_dirs'    => ['routes'],
			'cache_enabled'   => true,
			'cache_ttl'       => 3600,
			'cache_revision'  => '1',
		]);

		$request = new HttpRequest(false, 'example.com', '127.0.0.1', '/api/docs.json');
		SwaggerService::generateJson($request);

		$settings = SwaggerService::getSettings();
		$finder   = $this->invokePrivateStatic(SwaggerService::class, 'prepareFinder', [$settings]);
		$cacheId  = $this->invokePrivateStatic(SwaggerService::class, 'buildCacheId', [$request, $settings, $finder]);

		$cache = Application::getInstance()->getManagedCache();
		$this->assertIsString($cache->get($cacheId));
	}

	public function testEmptyIncludeAndExcludeScansAllDirsInModule(): void
	{
		$moduleId = 'test.api';
		$moduleRoot = $this->createFixtureModule($moduleId);
		mkdir($moduleRoot . '/lib', 0777, true);
		mkdir($moduleRoot . '/tests', 0777, true);

		$this->setSwaggerSettings([
			'include_modules' => [$moduleId],
			'include_dirs'    => [],
			'exclude_dirs'    => [],
			'cache_enabled'   => false,
		]);

		$settings = SwaggerService::getSettings();
		$finder   = $this->invokePrivateStatic(SwaggerService::class, 'prepareFinder', [$settings]);

		$this->assertContains($moduleRoot . '/routes', $finder);
		$this->assertContains($moduleRoot . '/lib', $finder);
		$this->assertContains($moduleRoot . '/tests', $finder);
	}

	public function testResetCacheInvalidatesCache(): void
	{
		$moduleId = 'test.api';
		$this->createFixtureModule($moduleId);
		$this->setSwaggerSettings([
			'include_modules'      => [$moduleId],
			'include_dirs'         => ['routes'],
			'cache_enabled'        => true,
			'cache_ttl'            => 3600,
			'cache_reset_enabled'  => true,
			'cache_reset_token'    => 'secret',
		]);

		$request = new HttpRequest(false, 'example.com', '127.0.0.1', '/api/docs.json');

		$this->assertSame('MISS', SwaggerService::generateJson($request)['cache_status']);
		$this->assertSame('HIT', SwaggerService::generateJson($request)['cache_status']);

		$legacyRequest = new HttpRequest(false, 'example.com', '127.0.0.1', '/api/docs.json?cache_reset=1&cache_reset_token=secret');
		$this->assertSame('200 OK', Documentation::json($legacyRequest)->status);
		$this->assertSame('HIT', SwaggerService::generateJson($request)['cache_status']);

		$postRequest = new HttpRequest(false, 'example.com', '127.0.0.1', '/api/docs.json', 'POST', [
			'X-K4T-Docs-Cache-Reset-Token' => 'secret',
		]);
		$reset = Documentation::resetCache($postRequest);
		$this->assertSame('200 OK', $reset->status);
		$this->assertTrue($reset->data['cleared']);
		$this->assertSame('RESET', $reset->data['cache_status']);

		$this->assertSame('MISS', SwaggerService::generateJson($request)['cache_status']);
	}

	public function testCacheResetTokenValidation(): void
	{
		$this->setSwaggerSettings([
			'cache_reset_enabled' => true,
			'cache_reset_token'   => 'secret',
		]);

		$this->assertFalse(SwaggerService::isCacheResetAllowed(null));
		$this->assertFalse(SwaggerService::isCacheResetAllowed('wrong'));
		$this->assertTrue(SwaggerService::isCacheResetAllowed('secret'));

		$this->setSwaggerSettings(['cache_reset_enabled' => true]);
		$this->assertFalse(SwaggerService::isCacheResetAllowed(null));
	}

	public function testScalarScriptUrlDependsOnModuleLocation(): void
	{
		$method = new \ReflectionMethod(Documentation::class, 'getScalarScriptUrl');
		$previousRoot = $_SERVER['DOCUMENT_ROOT'] ?? null;
		$_SERVER['DOCUMENT_ROOT'] = $this->tmpDir;

		try {
			$this->assertSame('/bitrix/js/k4t.docs/scalar/standalone.js', $method->invoke(null));

			$assets = '/local/modules/k4t.docs/install/assets/scalar';
			mkdir($this->tmpDir . $assets, 0777, true);
			touch($this->tmpDir . $assets . '/standalone.js');
			$this->assertSame($assets . '/standalone.js', $method->invoke(null));
		} finally {
			$_SERVER['DOCUMENT_ROOT'] = $previousRoot;
		}
	}

	private function setSwaggerSettings(array $settings): void
	{
		$base = [
			'enabled'               => true,
			'allowed_groups'        => [],
			'allowed_ips'           => [],
			'cache_enabled'         => true,
			'cache_ttl'             => 3600,
			'cache_revision'        => '1',
			'cache_reset_enabled'   => false,
			'cache_reset_token'     => '',
			'debug_headers_enabled' => false,
			'servers'               => [],
			'include_dirs'          => ['routes'],
			'exclude_dirs'          => [],
			'include_modules'       => [],
		];

		Configuration::setValue('k4t.docs', 'swagger_settings', array_replace($base, $settings));
	}

	private function createFixtureModule(string $moduleId): string
	{
		$moduleRoot = $this->tmpDir . '/' . $moduleId;
		$routesPath = $moduleRoot . '/routes';
		mkdir($routesPath, 0777, true);
		ModuleManager::setInstalledModules([$moduleId => []]);

		$className = 'K4TDocsFixtureRoot' . str_replace('.', '_', uniqid('', true));
		$fixture   = sprintf(
			<<<'PHP'
<?php

use OpenApi\Attributes as OA;

#[OA\OpenApi(
	info: new OA\Info(title: 'Test API', version: '1.0.0'),
	paths: [
		new OA\PathItem(
			path: '/ping',
			get: new OA\Get(
				responses: [
					new OA\Response(response: 200, description: 'ok')
				]
			)
		)
	]
)]
final class %s {}
PHP,
			$className
		);

		$filePath = $routesPath . '/docs.php';
		file_put_contents($filePath, $fixture);
		file_put_contents($moduleRoot . '/include.php', "<?php\nrequire_once __DIR__ . '/routes/docs.php';\n");

		return $moduleRoot;
	}

	private function invokePrivateStatic(string $className, string $methodName, array $args): mixed
	{
		$reflection = new \ReflectionClass($className);
		$method     = $reflection->getMethod($methodName);

		return $method->invokeArgs(null, $args);
	}

	private function removeDir(string $path): void
	{
		if (!is_dir($path)) {
			return;
		}

		$items = scandir($path);
		if ($items === false) {
			return;
		}

		foreach ($items as $item) {
			if ($item === '.' || $item === '..') {
				continue;
			}

			$fullPath = $path . '/' . $item;
			if (is_dir($fullPath)) {
				$this->removeDir($fullPath);
			} else {
				unlink($fullPath);
			}
		}

		rmdir($path);
	}
}
