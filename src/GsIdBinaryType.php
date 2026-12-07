<?php

declare(strict_types=1);

namespace GalacticShrine\Ender\DoctrineGsId;

use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\Type;
use GalacticShrine\Ender\Bridge\GsId\GsIdIdentifier;
use GalacticShrine\GsId\GsId;
use GalacticShrine\GsId\GsIdException;

/** An Ender identifier stored as the native 32 GsId bytes. */
final class GsIdBinaryType extends Type
{
    public const NAME = 'ender_gsid_binary';
    private const LENGTH = 32;

    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getBinaryTypeDeclarationSQL(['length' => self::LENGTH, 'fixed' => true]);
    }

    public function getBindingType(): ParameterType
    {
        return ParameterType::BINARY;
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if ($value === null) {
            return null;
        }
        if ($value instanceof GsIdIdentifier) {
            $value = $value->ToGsId();
        }
        if (is_string($value)) {
            try {
                $value = GsId::fromString($value);
            } catch (GsIdException $error) {
                throw ValueNotConvertible::new($value, self::NAME, 'Expected valid GsId text.', $error);
            }
        }
        if (!$value instanceof GsId) {
            throw InvalidType::new($value, self::NAME, ['null', 'string', GsId::class, GsIdIdentifier::class]);
        }
        return $value->toBytes();
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?GsIdIdentifier
    {
        if ($value === null || $value instanceof GsIdIdentifier) {
            return $value;
        }
        if ($value instanceof GsId) {
            return new GsIdIdentifier($value);
        }
        if (is_resource($value) && get_resource_type($value) === 'stream') {
            $value = stream_get_contents($value, self::LENGTH + 1);
        }
        if (!is_string($value)) {
            throw InvalidType::new($value, self::NAME, ['null', 'string', 'stream', GsId::class, GsIdIdentifier::class]);
        }
        try {
            return new GsIdIdentifier(GsId::fromBytes($value));
        } catch (GsIdException $error) {
            throw ValueNotConvertible::new('[' . strlen($value) . ' bytes]', self::NAME, 'Expected exactly 32 GsId bytes.', $error);
        }
    }
}
