<?php

declare(strict_types=1);

namespace Tests\Unit\Mcp;

use App\Mcp\Support\Text;
use PHPUnit\Framework\TestCase;

final class RedactorTest extends TestCase
{
    public function test_bearer_tokens_are_redacted(): void
    {
        $this->assertSame(
            'Authorization: Bearer [REDACTED]',
            Text::output('Authorization: Bearer 1|abcdefghijklmnopqrstuvwxyz0123456789'),
        );
    }

    public function test_json_secrets_are_redacted(): void
    {
        $output = Text::output('{"email":"a@b.test","password":"Password123","token":"abc"}');

        $this->assertStringNotContainsString('Password123', $output);
        $this->assertStringNotContainsString('"abc"', $output);
        $this->assertStringContainsString('[REDACTED]', $output);
    }

    public function test_output_is_truncated(): void
    {
        $output = Text::limit(str_repeat('a', 100), 20);

        $this->assertStringContainsString('truncated', $output);
        $this->assertLessThan(100, strlen($output));
    }
}
