<?php

declare(strict_types=1);

namespace App\Shared\Outbox\Application;

use InvalidArgumentException;
use LogicException;

final readonly class OutboxJobHandlerRegistry
{
    /**
     * @var array<string, OutboxJobHandler>
     */
    private array $handlers;

    /**
     * @param iterable<OutboxJobHandler> $handlers
     */
    public function __construct(iterable $handlers)
    {
        $registeredHandlers = [];
        foreach ($handlers as $handler) {
            if (!$handler instanceof OutboxJobHandler) {
                throw new InvalidArgumentException('Outbox handlers must implement OutboxJobHandler.');
            }

            $messageType = $handler->messageType();
            if (isset($registeredHandlers[$messageType])) {
                throw new LogicException(sprintf('More than one outbox handler is registered for "%s".', $messageType));
            }

            $registeredHandlers[$messageType] = $handler;
        }

        $this->handlers = $registeredHandlers;
    }

    public function find(string $messageType): ?OutboxJobHandler
    {
        return $this->handlers[$messageType] ?? null;
    }
}
