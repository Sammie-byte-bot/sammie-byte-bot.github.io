<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Shopware;

use DhyabiNanoUcp\Ucp\CheckoutIdResolver;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Ucp\Sdk\Model\RequestContext;

/**
 * Finds the checkout id of the running UCP operation in the HTTP request:
 *
 *  - REST: `/ucp/v1/checkout-sessions/{id}` (update) and `/ucp/v1/checkout-sessions/{id}/complete`;
 *  - MCP: a JSON-RPC `tools/call` of `update_checkout` or `complete_checkout` with an `id` argument.
 *
 * Anything else (create, A2A, an unknown transport) resolves to null, and the handler refuses.
 */
final class RequestStackCheckoutIdResolver implements CheckoutIdResolver
{
    private const PATH_RE = '#/ucp/v1/checkout-sessions/([^/]+)(?:/complete)?/?$#D';
    private const MCP_TOOLS = ['update_checkout', 'complete_checkout'];

    public function __construct(
        private readonly RequestStack $requestStack,
    ) {
    }

    public function resolve(RequestContext $context): ?string
    {
        foreach ([$this->requestStack->getCurrentRequest(), $this->requestStack->getMainRequest()] as $request) {
            if (null === $request) {
                continue;
            }
            $id = self::fromPath($request) ?? self::fromMcp($request);
            if (null !== $id) {
                return $id;
            }
        }

        return null;
    }

    private static function fromPath(Request $request): ?string
    {
        if (1 !== preg_match(self::PATH_RE, $request->getPathInfo(), $m)) {
            return null;
        }
        $attribute = $request->attributes->get('id');

        return \is_string($attribute) && '' !== $attribute ? $attribute : rawurldecode($m[1]);
    }

    private static function fromMcp(Request $request): ?string
    {
        if (!$request->isMethod('POST') || !str_contains((string) $request->headers->get('Content-Type'), 'json')) {
            return null;
        }
        try {
            $body = json_decode((string) $request->getContent(), true, 64, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        if (!\is_array($body) || ($body['method'] ?? null) !== 'tools/call') {
            return null;
        }
        $params = \is_array($body['params'] ?? null) ? $body['params'] : [];
        if (!\in_array($params['name'] ?? null, self::MCP_TOOLS, true)) {
            return null;
        }
        $id = \is_array($params['arguments'] ?? null) ? ($params['arguments']['id'] ?? null) : null;

        return \is_string($id) && '' !== $id ? $id : null;
    }
}
