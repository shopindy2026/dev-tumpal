<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AuditLogContextService
{
    /**
     * @return array{entity_type:?string, entity_id:?string, metadata:array<string, mixed>}
     */
    public function buildFromRequest(Request $request): array
    {
        $route = $request->route();
        $entityType = null;
        $entityId = null;
        $routeParameters = [];

        if ($route !== null) {
            foreach ($route->parameters() as $key => $value) {
                if ($value instanceof Model) {
                    $routeParameters[$key] = [
                        'type' => class_basename($value),
                        'id' => (string) $value->getKey(),
                    ];

                    if ($entityType === null) {
                        $entityType = class_basename($value);
                        $entityId = (string) $value->getKey();
                    }

                    continue;
                }

                if (is_scalar($value) || $value === null) {
                    $routeParameters[$key] = (string) $value;

                    if ($entityType === null && $value !== null) {
                        $entityType = ucfirst(str_replace(['-', '_'], ' ', (string) $key));
                        $entityId = (string) $value;
                    }
                }
            }
        }

        return [
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'metadata' => [
                'path' => $request->path(),
                'route_name' => $route?->getName(),
                'route_parameters' => $routeParameters,
            ],
        ];
    }
}
