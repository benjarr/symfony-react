<?php

namespace App\Serializer;

use Symfony\Component\Serializer\Exception\InvalidArgumentException;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

class PatchedDateTimeNormalizer implements NormalizerInterface, DenormalizerInterface
{
    public const FORMAT_KEY = 'datetime_format';
    public const TIMEZONE_KEY = 'datetime_timezone';

    private array $defaultContext = [
        self::FORMAT_KEY => \DateTime::RFC3339,
        self::TIMEZONE_KEY => null,
    ];

    public function __construct(array $defaultContext = [])
    {
        $this->defaultContext = array_merge(
            $this->defaultContext,
            $defaultContext
        );
    }

    /**
     * Returns the supported types for normalization and denormalization.
     */
    public function getSupportedTypes(?string $format): array
    {
        return [
            \DateTimeInterface::class => true,
            \DateTimeImmutable::class => true,
            \DateTime::class => true,
        ];
    }

    /**
     * Normalizes a DateTimeInterface object into a string.
     */
    public function normalize(
        mixed $data,
        ?string $format = null,
        array $context = []
    ): string {
        if (!$data instanceof \DateTimeInterface) {
            throw new InvalidArgumentException(
                'The object must implement the "\DateTimeInterface".'
            );
        }

        $dateTimeFormat = $context[self::FORMAT_KEY]
            ?? $this->defaultContext[self::FORMAT_KEY];

        $timezone = $this->getTimezone($context);

        if (null !== $timezone) {
            $data = clone $data;
            $data = $data->setTimezone($timezone);
        }

        return $data->format($dateTimeFormat);
    }

    public function supportsNormalization(
        mixed $data,
        ?string $format = null,
        array $context = []
    ): bool {
        return $data instanceof \DateTimeInterface;
    }

    /**
     * Denormalizes a string into DateTime or DateTimeImmutable.
     */
    public function denormalize(
        mixed $data,
        string $type,
        ?string $format = null,
        array $context = []
    ): mixed {
        $dateTimeFormat = $context[self::FORMAT_KEY] ?? null;
        $timezone = $this->getTimezone($context);

        if ('' === $data || null === $data) {
            throw new NotNormalizableValueException(
                'The data is either an empty string or null, you should pass a string that can be parsed with the passed format or a valid DateTime string.'
            );
        }

        if (!is_string($data)) {
            throw new NotNormalizableValueException(
                sprintf('Expected a string, got "%s".', get_debug_type($data))
            );
        }

        if (null !== $dateTimeFormat) {
            $object = \DateTime::class === $type
                ? \DateTime::createFromFormat($dateTimeFormat, $data, $timezone)
                : \DateTimeImmutable::createFromFormat($dateTimeFormat, $data, $timezone);

            if (false !== $object) {
                return $object;
            }

            $dateTimeErrors = \DateTime::class === $type
                ? \DateTime::getLastErrors()
                : \DateTimeImmutable::getLastErrors();

            $errors = $dateTimeErrors['errors'] ?? [];

            throw new NotNormalizableValueException(
                sprintf(
                    'Parsing datetime string "%s" using format "%s" resulted in parsing errors: %s',
                    $data,
                    $dateTimeFormat,
                    implode("\n", $this->formatDateTimeErrors($errors))
                )
            );
        }

        try {
            return \DateTime::class === $type
                ? new \DateTime($data, $timezone)
                : new \DateTimeImmutable($data, $timezone);
        } catch (\Exception $e) {
            if ($context['disable_type_enforcement'] ?? false) {
                return $data;
            }

            throw new NotNormalizableValueException(
                $e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }
    }

    public function supportsDenormalization(
        mixed $data,
        string $type,
        ?string $format = null,
        array $context = []
    ): bool {
        return isset(self::getSupportedDateTimeTypes()[$type]);
    }

    private static function getSupportedDateTimeTypes(): array
    {
        return [
            \DateTimeInterface::class => true,
            \DateTimeImmutable::class => true,
            \DateTime::class => true,
        ];
    }

    /**
     * @return string[]
     */
    private function formatDateTimeErrors(array $errors): array
    {
        $formattedErrors = [];

        foreach ($errors as $position => $message) {
            $formattedErrors[] = sprintf(
                'at position %d: %s',
                $position,
                $message
            );
        }

        return $formattedErrors;
    }

    private function getTimezone(array $context): ?\DateTimeZone
    {
        $dateTimeZone = $context[self::TIMEZONE_KEY]
            ?? $this->defaultContext[self::TIMEZONE_KEY];

        if (null === $dateTimeZone) {
            return null;
        }

        return $dateTimeZone instanceof \DateTimeZone
            ? $dateTimeZone
            : new \DateTimeZone($dateTimeZone);
    }
}