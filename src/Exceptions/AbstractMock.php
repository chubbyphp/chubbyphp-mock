<?php

declare(strict_types=1);

namespace Chubbyphp\Mock\Exceptions;

use Chubbyphp\Mock\Utils;

abstract class AbstractMock extends \RuntimeException
{
    /**
     * @param array<int, bool> &$splObjectIds
     */
    final protected function getData(mixed $value, array &$splObjectIds = []): mixed
    {
        return match (true) {
            \is_array($value) => $this->getArrayData($value, $splObjectIds),
            \is_object($value) => $this->getObjectData($value, $splObjectIds),
            \is_resource($value) => '(resource)',
            default => $value,
        };
    }

    /**
     * @param array<mixed>     $value
     * @param array<int, bool> &$splObjectIds
     *
     * @return array<mixed>
     */
    private function getArrayData(array $value, array &$splObjectIds): array
    {
        $data = [];
        foreach ($value as $subKey => $subValue) {
            $data[$subKey] = $this->getData($subValue, $splObjectIds);
        }

        return $data;
    }

    /**
     * @param array<int, bool> &$splObjectIds
     *
     * @return array<mixed>|string
     */
    private function getObjectData(object $value, array &$splObjectIds): array|string
    {
        $splObjectId = spl_object_id($value);

        if (isset($splObjectIds[$splObjectId])) {
            return '(recursion)';
        }

        $splObjectIds[$splObjectId] = true;

        if ($value instanceof \Throwable) {
            return $this->getThrowableData($value);
        }

        $reflectionObject = new \ReflectionObject($value);

        $data = $this->getSerializedObjectData($reflectionObject, $value, $splObjectIds)
            ?? $this->getPropertiesObjectData($reflectionObject, $value, $splObjectIds);

        $data['__CLASS__'] = $value::class;

        return $data;
    }

    /**
     * @param array<int, bool> &$splObjectIds
     *
     * @return null|array<mixed>
     */
    private function getSerializedObjectData(
        \ReflectionObject $reflectionObject,
        object $value,
        array &$splObjectIds
    ): ?array {
        foreach (['__serialize', '__sleep'] as $method) {
            if ($reflectionObject->hasMethod($method)) {
                $reflectionMethod = $reflectionObject->getMethod($method);

                /** @var array<mixed> */
                return $this->getData($reflectionMethod->invoke($value), $splObjectIds);
            }
        }

        return null;
    }

    /**
     * @param array<int, bool> &$splObjectIds
     *
     * @return array<mixed>
     */
    private function getPropertiesObjectData(
        \ReflectionObject $reflectionObject,
        object $value,
        array &$splObjectIds
    ): array {
        $data = [];
        foreach ($reflectionObject->getProperties() as $reflectionProperty) {
            $subKey = $reflectionProperty->getName();
            $subValue = Utils::getPropertyValue($reflectionProperty, $value);

            $data[$subKey] = $this->getData($subValue, $splObjectIds);
        }

        return $data;
    }

    /**
     * @return array<mixed>
     */
    private function getThrowableData(\Throwable $value): array
    {
        return [
            'message' => $value->getMessage(),
            'code' => $value->getCode(),
            'file' => Utils::replaceProjectInPath($value->getFile()),
            'line' => $value->getLine(),
            'previous' => $value->getPrevious() ? $this->getThrowableData($value->getPrevious()) : null,
            '__CLASS__' => $value::class,
        ];
    }
}
