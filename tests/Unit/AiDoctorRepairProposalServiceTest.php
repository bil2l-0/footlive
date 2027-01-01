<?php

namespace Tests\Unit;

use App\Services\AiDoctor\RepairProposalService;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AiDoctorRepairProposalServiceTest extends TestCase
{
    public function test_only_php_source_paths_in_approved_roots_are_eligible(): void
    {
        $service = new RepairProposalService();
        $method = new \ReflectionMethod($service, 'assertAllowedPath');

        foreach ([
            'app/Services/ExampleService.php',
            'routes/web.php',
            'config/ai-doctor.php',
            'resources/views/admin/example.blade.php',
        ] as $path) {
            $method->invoke($service, $path);
            $this->assertTrue(true);
        }
    }

    public function test_sensitive_or_untrusted_paths_are_rejected(): void
    {
        $service = new RepairProposalService();
        $method = new \ReflectionMethod($service, 'assertAllowedPath');

        foreach ([
            '.env',
            'database/migrations/0000_create_users.php',
            'vendor/package/file.php',
            'app/../.env',
            '/etc/passwd.php',
            'app/Models/User.php',
            'app/Http/Middleware/AdminMiddleware.php',
            'config/database.php',
            'app/Models/User.php.txt',
        ] as $path) {
            try {
                $method->invoke($service, $path);
                $this->fail('Expected path to be rejected: '.$path);
            } catch (\ReflectionException $exception) {
                throw $exception;
            } catch (\Throwable $exception) {
                $this->assertInstanceOf(HttpException::class, $exception);
            }
        }
    }
}
