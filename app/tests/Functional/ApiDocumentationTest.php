<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Every API operation must be documented: a tag and at least one described response.
 */
final class ApiDocumentationTest extends KernelTestCase
{
    public function testEveryOperationIsDocumented(): void
    {
        $json = static::getContainer()->get('nelmio_api_doc.generator')->generate()->toJson();
        $spec = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($spec);
        self::assertIsArray($spec['paths'] ?? null);
        $components = $spec['components'] ?? null;
        self::assertIsArray($components);
        $schemas = $components['schemas'] ?? null;
        self::assertIsArray($schemas);

        $undocumented = [];
        $operations = 0;

        foreach ($spec['paths'] as $path => $item) {
            self::assertIsArray($item);

            foreach (['get', 'post', 'put', 'patch', 'delete'] as $method) {
                $operation = $item[$method] ?? null;

                if (!\is_array($operation)) {
                    continue;
                }

                ++$operations;
                $responses = \is_array($operation['responses'] ?? null) ? array_keys($operation['responses']) : [];

                if ([] === ($operation['tags'] ?? []) || [] === $responses || \in_array('default', $responses, true)) {
                    $undocumented[] = strtoupper($method).' '.$path;
                }
            }
        }

        self::assertGreaterThan(80, $operations);
        self::assertSame([], $undocumented, 'Add #[OA\Tag] and a response attribute (DataResponse, ListResponse, OA\Response).');

        $feedback = $schemas['FeedbackRequest'] ?? null;
        self::assertIsArray($feedback);
        self::assertSame(['email', 'subject', 'message'], $feedback['required'] ?? null, 'Helper methods must not leak into request schemas.');

        preg_match_all('~#/components/schemas/([A-Za-z0-9_.]+)~', $json, $matches);
        $unresolved = array_values(array_diff(array_unique($matches[1]), array_keys($schemas)));
        self::assertSame([], $unresolved);
    }
}
