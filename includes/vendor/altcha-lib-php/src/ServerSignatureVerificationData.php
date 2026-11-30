<?php

namespace AltchaOrg\Altcha;


class ServerSignatureVerificationData implements \ArrayAccess, \JsonSerializable
{
    
    public function __construct(
        private readonly array $data = [],
    ) {
    }

    public function __get(string $name): mixed
    {
        return $this->data[$name] ?? null;
    }

    public function __isset(string $name): bool
    {
        return isset($this->data[$name]);
    }

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->data[$offset]);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->data[$offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new \LogicException('ServerSignatureVerificationData is read-only.');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new \LogicException('ServerSignatureVerificationData is read-only.');
    }

    
    public function jsonSerialize(): array
    {
        return $this->data;
    }

    
    public function toArray(): array
    {
        return $this->data;
    }
}
