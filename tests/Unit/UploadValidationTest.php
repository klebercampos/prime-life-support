<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Portal\Controllers\TicketController;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class UploadValidationTest extends TestCase
{
    public function testRejectsPhpAndDoubleExtensions(): void
    {
        $method = new ReflectionMethod(TicketController::class, 'isDangerousUploadName');
        $controller = new TicketController($this->createStub(\PDO::class), []);

        $this->assertTrue($method->invoke($controller, 'shell.php'));
        $this->assertTrue($method->invoke($controller, 'invoice.pdf.php'));
        $this->assertTrue($method->invoke($controller, 'photo.jpg.php'));
        $this->assertTrue($method->invoke($controller, 'a.b.pdf'));
        $this->assertFalse($method->invoke($controller, 'report.pdf'));
        $this->assertFalse($method->invoke($controller, 'photo.jpg'));
    }

    public function testRejectsOversizedAndDisallowedTypes(): void
    {
        $method = new ReflectionMethod(TicketController::class, 'validateUploads');
        $controller = new TicketController($this->createStub(\PDO::class), []);

        $tmp = tempnam(sys_get_temp_dir(), 'qaup');
        $this->assertIsString($tmp);
        file_put_contents($tmp, "%PDF-1.4\n");

        $tooBig = [
            [
                'name' => 'huge.pdf',
                'type' => 'application/pdf',
                'tmp_name' => $tmp,
                'error' => UPLOAD_ERR_OK,
                'size' => 50 * 1024 * 1024,
            ],
        ];
        $errorsBig = $method->invoke($controller, $tooBig);
        $this->assertArrayHasKey('client.error.upload_size', $errorsBig);

        $phpFile = [
            [
                'name' => 'x.php',
                'type' => 'application/x-php',
                'tmp_name' => $tmp,
                'error' => UPLOAD_ERR_OK,
                'size' => 100,
            ],
        ];
        $errorsPhp = $method->invoke($controller, $phpFile);
        $this->assertArrayHasKey('client.error.upload_type', $errorsPhp);

        @unlink($tmp);
    }
}
