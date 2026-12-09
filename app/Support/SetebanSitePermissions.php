<?php

namespace App\Support;

/**
 * Matriz oficial de permissões granulares por recurso do módulo "SETEBAN — Site".
 */
class SetebanSitePermissions
{
    /**
     * @var list<string>
     */
    public const RESOURCES = [
        'midias',
        'unidades',
        'horarios',
        'cursos',
        'disciplinas',
        'valores',
        'contato',
        'blog',
    ];

    /**
     * @var list<string>
     */
    public const ACTIONS = [
        'view',
        'create',
        'update',
        'delete',
    ];

    public static function gateName(string $resource, string $action): string
    {
        return "seteban_site.{$resource}.{$action}";
    }

    public static function isValid(string $resource, string $action): bool
    {
        return in_array($resource, self::RESOURCES, true)
            && in_array($action, self::ACTIONS, true);
    }

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        $permissions = [];

        foreach (self::RESOURCES as $resource) {
            foreach (self::ACTIONS as $action) {
                $permissions[] = self::gateName($resource, $action);
            }
        }

        return $permissions;
    }
}
