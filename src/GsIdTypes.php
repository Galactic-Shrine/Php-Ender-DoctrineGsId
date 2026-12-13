<?php
declare(strict_types=1);
namespace GalacticShrine\Ender\DoctrineGsId;

use GalacticShrine\Translation\Contracts\ExceptionMessages;
use Doctrine\DBAL\Types\TypeRegistry;

/** Register explicitly on the connection's registry before creating its entity manager. */
final class GsIdTypes
{
    public const DEFAULT = GsIdBinaryType::NAME;

    public static function Register(TypeRegistry $Registry): void
    {
        $Types = [GsIdBinaryType::NAME => GsIdBinaryType::class, GsIdType::NAME => GsIdType::class];
        foreach ($Types as $Name => $Class) {
            if ($Registry->has($Name) && !$Registry->get($Name) instanceof $Class) {
                $Exception = new \LogicException(sprintf('The %s type is already registered by another implementation.', $Name));
                if (class_exists(ExceptionMessages::class)) {
                    ExceptionMessages::Attach(
                        $Exception,
                        'ender.doctrine.identifier_type_conflict',
                    );
                }
                throw $Exception;
            }
        }
        foreach ($Types as $Name => $Class) {
            if (!$Registry->has($Name)) {
                $Registry->register($Name, $Class);
            }
        }
    }
}
