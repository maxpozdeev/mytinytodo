<?php declare(strict_types=1);

/*
    This file is a part of myTinyTodo.
    (C) Copyright 2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

enum MTTSessionPolicy: string
{
    case None = 'none';
    case Lazy = 'lazy';
    case Required = 'required';
}

enum MTTAuthPolicy: string
{
    case None = 'none';
    case Stateless = 'stateless';
    case Session = 'session';
}

/**
 * Web route definition.
 */
final class MTTRoute
{
    /**
     * @param string[] $methods
     */
    public function __construct(
        public readonly string $name,
        public readonly Closure|string|array $handler,
        public readonly array $params = [],
        public readonly array $methods = ['GET'],
        public readonly MTTAuthPolicy $auth = MTTAuthPolicy::Session,
        public readonly MTTSessionPolicy $session = MTTSessionPolicy::Required,
        public readonly bool $token = true,
        public readonly bool $extensions = true,
    ) {
    }

    public function allowsMethod(string $method): bool
    {
        return in_array(strtoupper($method), $this->methods, true);
    }

    public static function notFound(): self
    {
        return new self(
            name: 'notFound',
            handler: 'page_404',
            auth: MTTAuthPolicy::None,
            session: MTTSessionPolicy::None,
            token: false,
            extensions: false,
        );
    }

    /**
     * @param string[] $methods
     */
    public static function methodNotAllowed(array $methods): self
    {
        return new self(
            name: 'methodNotAllowed',
            handler: 'page_405',
            methods: $methods,
            auth: MTTAuthPolicy::None,
            session: MTTSessionPolicy::None,
            token: false,
            extensions: false,
        );
    }
}
