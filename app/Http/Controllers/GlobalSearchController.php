<?php

namespace App\Http\Controllers;

use App\Services\InventoryService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GlobalSearchController extends Controller
{
    public function search(Request $request)
    {
        $query = $request->input('q');

        if (! $query || mb_strlen($query) < 2) {
            return response()->json([]);
        }

        $user = auth()->user();
        if (! $user) {
            return response()->json([]);
        }

        $puedeVerControlados = $user->hasRole('Administrador') || $user->can('ver.despacho_controlado');
        $controladosNombres = InventoryService::controlados();

        $results = [];
        $searchTerm = '%' . $query . '%';

        // lotes en bodega (solo si el usuario tiene ver.inventario)
        if ($user->can('ver.inventario')) {
            try {
                $inventario = DB::table('inventories')
                    ->where('cantidad', '>', 0)
                    ->when(! $puedeVerControlados, function ($q) use ($controladosNombres) {
                        $q->whereNotIn('categoria', ['Fármacos Controlados', 'Estupefacientes'])
                            ->whereNotIn('producto', $controladosNombres);
                    })
                    ->where(function ($q) use ($searchTerm) {
                        $q->where('lote', 'LIKE', $searchTerm)
                            ->orWhere('producto', 'LIKE', $searchTerm)
                            ->orWhere('correlativo_interno', 'LIKE', $searchTerm)
                            ->orWhere('rut_proveedor', 'LIKE', $searchTerm);
                    })
                    ->limit(4)->get();

                foreach ($inventario as $inv) {
                    $results[] = [
                        'type' => 'Stock en Bodega',
                        'title' => $inv->producto,
                        'subtitle' => 'Lote: ' . ($inv->lote ?? 'S/L') . ' | Disp: ' . $inv->cantidad . ' uds.' . (! empty($inv->estante) ? ' · Estante ' . $inv->estante : ''),
                        'url' => route('inventory.index') . '?search=' . urlencode($inv->lote ?? $inv->producto),
                        'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"></path>',
                    ];
                }
            } catch (\Exception $e) {
            }

            // catalogo maestro de productos
            try {
                $productos = DB::table('products')
                    ->where('nombre', 'LIKE', $searchTerm)
                    ->when(! $puedeVerControlados, function ($q) use ($controladosNombres) {
                        $q->whereNotIn('nombre', $controladosNombres);
                    })
                    ->limit(3)->get();

                foreach ($productos as $prod) {
                    $results[] = [
                        'type' => 'Catálogo General',
                        'title' => $prod->nombre,
                        'subtitle' => 'Ficha maestra de producto',
                        'url' => route('inventory.index') . '?search=' . urlencode($prod->nombre),
                        'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"></path>',
                    ];
                }
            } catch (\Exception $e) {
            }
        }

        // proveedores (solo si el usuario tiene ver.proveedores)
        if ($user->can('ver.proveedores')) {
            try {
                $proveedores = DB::table('providers')
                    ->where(function ($q) use ($searchTerm) {
                        $q->where('name', 'LIKE', $searchTerm)
                            ->orWhere('business_line', 'LIKE', $searchTerm)
                            ->orWhere('rut', 'LIKE', $searchTerm)
                            ->orWhere('email', 'LIKE', $searchTerm);
                    })
                    ->limit(3)->get();

                foreach ($proveedores as $prov) {
                    $results[] = [
                        'type' => 'Proveedores',
                        'title' => $prov->name ?? 'Proveedor Externo',
                        'subtitle' => 'RUT: ' . ($prov->rut ?? 'S/R') . ($prov->category ? ' | ' . $prov->category : ''),
                        'url' => route('providers.index') . '?search=' . urlencode($prov->rut ?? $prov->name ?? ''),
                        'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>',
                    ];
                }
            } catch (\Exception $e) {
            }
        }

        // solicitudes de establecimientos y cesfam
        if ($user->can('ver.despacho') || $user->can('ver.solicitudes') || $user->can('ver.solicitudes_cesfam')) {
            try {
                $solicitudes = DB::table('establishment_requests')
                    ->where(function ($q) use ($searchTerm) {
                        $q->where('numero_solicitud', 'LIKE', $searchTerm)
                            ->orWhere('establecimiento', 'LIKE', $searchTerm)
                            ->orWhere('responsable', 'LIKE', $searchTerm);
                    })
                    ->limit(3)->get();

                foreach ($solicitudes as $sol) {
                    $esCesfam = InventoryService::esCesfam($sol->establecimiento ?? '');
                    if ($user->can('ver.despacho')) {
                        $urlSolicitud = route('dispatch.index', ['solicitud_id' => $sol->id]);
                    } elseif ($esCesfam && $user->can('ver.solicitudes_cesfam')) {
                        $urlSolicitud = route('requests.cesfam');
                    } elseif (! $esCesfam && $user->can('ver.solicitudes')) {
                        $urlSolicitud = route('requests.index');
                    } else {
                        continue;
                    }

                    $results[] = [
                        'type' => 'Solicitud (' . $sol->estado . ')',
                        'title' => $sol->numero_solicitud . ' — ' . $sol->establecimiento,
                        'subtitle' => 'Responsable: ' . ($sol->responsable ?? 'S/R') . ' | Fecha: ' . $sol->fecha_solicitud,
                        'url' => $urlSolicitud,
                        'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>',
                    ];
                }
            } catch (\Exception $e) {
            }
        }

        return response()->json($results);
    }

    public function notifications()
    {
        $notifications = [];

        try {
            $user = auth()->user();
            if (! $user) {
                return response()->json(['count' => 0, 'data' => []]);
            }

            $puedeVerControlados = $user->hasRole('Administrador') || $user->can('ver.despacho_controlado');
            $controladosNombres = $puedeVerControlados ? [] : InventoryService::controlados();

            // solicitudes asignadas al usuario, o pendientes de asignar si es administrador
            if ($user->can('ver.despacho')) {
                $misSolicitudes = DB::table('establishment_requests')
                    ->where('assigned_user_id', $user->id)
                    ->whereIn('estado', ['Pendiente', 'Asignada', 'Parcial'])
                    ->orderBy('created_at', 'desc')
                    ->limit(5)
                    ->get();

                foreach ($misSolicitudes as $sol) {
                    $notifications[] = [
                        'id' => "sol_asig_{$sol->id}",
                        'color' => 'text-teal-600',
                        'bg' => 'bg-teal-100',
                        'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path>',
                        'title' => "Solicitud {$sol->numero_solicitud} asignada a usted",
                        'message' => "{$sol->establecimiento} ({$sol->estado}). Haga clic para despachar.",
                        'time' => 'Despachar',
                        'url' => route('dispatch.index', ['solicitud_id' => $sol->id]),
                    ];
                }

                if ($user->hasRole('Administrador')) {
                    $sinAsignar = DB::table('establishment_requests')
                        ->whereNull('assigned_user_id')
                        ->whereIn('estado', ['Pendiente', 'Parcial'])
                        ->orderBy('created_at', 'desc')
                        ->limit(3)
                        ->get();

                    foreach ($sinAsignar as $sol) {
                        $notifications[] = [
                            'id' => "sol_sin_asig_{$sol->id}",
                            'color' => 'text-indigo-600',
                            'bg' => 'bg-indigo-100',
                            'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"></path>',
                            'title' => "Solicitud {$sol->numero_solicitud} sin asignar",
                            'message' => "{$sol->establecimiento} requiere asignación de trabajador.",
                            'time' => 'Asignar en Despacho',
                            'url' => route('dispatch.index'),
                        ];
                    }
                }
            }

            if ($user->hasRole('Administrador')) {
                // avisos de recuperacion de clave, solo para el modulo de usuarios
                $clavesPendientes = DB::table('password_reset_tokens')
                    ->where('status', 'pending')
                    ->count();

                if ($clavesPendientes > 0) {
                    $notifications[] = [
                        'id' => "pwd_reset_{$clavesPendientes}",
                        'color' => 'text-purple-600',
                        'bg' => 'bg-purple-100',
                        'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"></path>',
                        'title' => 'Recuperación de Contraseña',
                        'message' => "Hay {$clavesPendientes} usuario(s) solicitando restablecer su clave.",
                        'time' => 'Gestionar Claves',
                        'url' => route('users.index'),
                    ];
                }
            }

            // las alertas de lotes se agrupan en un resumen por tipo (antes se mostraban solo algunos lotes sueltos y la campana no reflejaba el total)
            $iconoAlerta = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>';
            $hoy = Carbon::now()->startOfDay();

            if ($user->can('ver.trazabilidad') || $user->can('ver.inventario')) {
                $baseVenc = DB::table('inventories')
                    ->where('estado', 'Disponible')
                    ->where('cantidad', '>', 0)
                    ->when(! $puedeVerControlados, function ($q) use ($controladosNombres) {
                        $q->whereNotIn('categoria', ['Fármacos Controlados', 'Estupefacientes'])
                            ->whereNotIn('producto', $controladosNombres);
                    })
                    ->whereNotNull('fecha_vencimiento');

                $urlVencimientos = $user->can('ver.inventario')
                    ? route('inventory.index', ['order_by' => 'vencimiento'])
                    : route('traceability.index');

                $vencidos = (clone $baseVenc)->where('fecha_vencimiento', '<', $hoy->toDateString())->count();
                if ($vencidos > 0) {
                    $notifications[] = [
                        'id' => "fefo_vencidos_{$vencidos}",
                        'color' => 'text-rose-700',
                        'bg' => 'bg-rose-100',
                        'icon' => $iconoAlerta,
                        'title' => 'Lotes vencidos con stock',
                        'message' => $vencidos === 1
                            ? 'Hay 1 lote vencido que aún figura como disponible.'
                            : "Hay {$vencidos} lotes vencidos que aún figuran como disponibles.",
                        'time' => 'Ver lotes',
                        'url' => $urlVencimientos,
                    ];
                }

                // mismo criterio que la tarjeta "alerta fefo (≤ 30 dias)" del panel principal
                $porVencerQuery = (clone $baseVenc)
                    ->where('fecha_vencimiento', '>=', $hoy->toDateString())
                    ->where('fecha_vencimiento', '<=', Carbon::now()->addDays(30)->toDateString());
                $porVencer = (clone $porVencerQuery)->count();
                if ($porVencer > 0) {
                    $masProximo = (clone $porVencerQuery)->orderBy('fecha_vencimiento', 'asc')->first();
                    $diasProx = (int) $hoy->diffInDays(Carbon::parse($masProximo->fecha_vencimiento)->startOfDay(), false);
                    $cuando = $diasProx <= 0 ? 'vence hoy' : ($diasProx === 1 ? 'vence mañana' : "vence en {$diasProx} días");

                    $notifications[] = [
                        'id' => "fefo_por_vencer_{$porVencer}",
                        'color' => 'text-rose-600',
                        'bg' => 'bg-rose-100',
                        'icon' => $iconoAlerta,
                        'title' => 'Alerta FEFO (≤ 30 días)',
                        'message' => ($porVencer === 1 ? '1 lote vence' : "{$porVencer} lotes vencen") . " en los próximos 30 días. El más próximo: lote {$masProximo->lote} de {$masProximo->producto} ({$cuando}).",
                        'time' => 'Ver lotes',
                        'url' => $urlVencimientos,
                    ];
                }
            }

            if ($user->can('ver.cuarentena')) {
                $baseCuar = DB::table('inventories')
                    ->where('estado', 'Cuarentena')
                    ->where('cantidad', '>', 0)
                    ->when(! $puedeVerControlados, function ($q) use ($controladosNombres) {
                        $q->whereNotIn('categoria', ['Fármacos Controlados', 'Estupefacientes'])
                            ->whereNotIn('producto', $controladosNombres);
                    });
                $enCuarentena = (clone $baseCuar)->count();

                if ($enCuarentena > 0) {
                    $masAntiguo = (clone $baseCuar)->orderByRaw('COALESCE(updated_at, created_at) asc')->first();
                    $dias = (int) floor(Carbon::parse($masAntiguo->updated_at ?? $masAntiguo->created_at)->startOfDay()->diffInDays($hoy));
                    $detalle = $dias == 0 ? 'enviado hoy' : "{$dias} días retenido";

                    $notifications[] = [
                        'id' => "cuarentena_{$enCuarentena}",
                        'color' => 'text-amber-600',
                        'bg' => 'bg-amber-100',
                        'icon' => $iconoAlerta,
                        'title' => 'Lotes en Cuarentena',
                        'message' => ($enCuarentena === 1 ? 'Hay 1 lote retenido' : "Hay {$enCuarentena} lotes retenidos") . " para revisión. El más antiguo: lote {$masAntiguo->lote} ({$detalle}).",
                        'time' => 'Revisar',
                        'url' => route('quarantine.index'),
                    ];
                }
            }

            if ($user->can('ver.inventario')) {
                $baseBajo = DB::table('inventories')
                    ->where('estado', 'Disponible')
                    ->where('cantidad', '>', 0)
                    ->when(! $puedeVerControlados, function ($q) use ($controladosNombres) {
                        $q->whereNotIn('categoria', ['Fármacos Controlados', 'Estupefacientes'])
                            ->whereNotIn('producto', $controladosNombres);
                    })
                    ->whereRaw('cantidad <= CASE WHEN minimo > 0 THEN minimo ELSE 0 END');
                $stockBajo = (clone $baseBajo)->count();

                if ($stockBajo > 0) {
                    $masBajo = (clone $baseBajo)->orderBy('cantidad', 'asc')->first();

                    $notifications[] = [
                        'id' => "stock_bajo_{$stockBajo}",
                        'color' => 'text-orange-600',
                        'bg' => 'bg-orange-100',
                        'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>',
                        'title' => 'Stock Bajo',
                        'message' => ($stockBajo === 1 ? '1 lote está' : "{$stockBajo} lotes están") . " en o bajo su stock mínimo. El más bajo: {$masBajo->producto} (quedan {$masBajo->cantidad} uds.).",
                        'time' => 'Reponer',
                        'url' => route('inventory.index', ['order_by' => 'stock_asc']),
                    ];
                }
            }

            $readRecords = DB::table('user_read_notifications')
                ->where('user_id', $user->id)
                ->pluck('updated_at', 'notification_key')
                ->all();

            $readKeys = array_keys($readRecords);

            $pendientes = [];
            $vistas = [];

            foreach ($notifications as $n) {
                if (in_array($n['id'], $readKeys)) {
                    $ts = $readRecords[$n['id']] ?? null;
                    $n['read_at_human'] = $ts ? Carbon::parse($ts)->locale('es')->diffForHumans() : 'Vista';
                    $vistas[] = $n;
                } else {
                    $pendientes[] = $n;
                }
            }
        } catch (\Throwable $e) {
            report($e);
            $pendientes = [];
            $vistas = [];
        }

        return response()->json([
            'count' => count($pendientes),
            'data' => collect($pendientes)->take(15)->values(),
            'read_count' => count($vistas),
            'read_data' => collect($vistas)->take(15)->values(),
        ]);
    }

    public function markAsRead(Request $request)
    {
        $user = auth()->user();
        if (!$user) {
            return response()->json(['ok' => false], 401);
        }

        $key = $request->input('id');
        if (!empty($key)) {
            DB::table('user_read_notifications')->updateOrInsert(
                ['user_id' => $user->id, 'notification_key' => $key],
                ['created_at' => now(), 'updated_at' => now()]
            );
        }

        return response()->json(['ok' => true]);
    }

    public function unmarkAsRead(Request $request)
    {
        $user = auth()->user();
        if (!$user) {
            return response()->json(['ok' => false], 401);
        }

        $key = $request->input('id');
        if (!empty($key)) {
            DB::table('user_read_notifications')
                ->where('user_id', $user->id)
                ->where('notification_key', $key)
                ->delete();
        }

        return response()->json(['ok' => true]);
    }

    public function markAllAsRead(Request $request)
    {
        $user = auth()->user();
        if (!$user) {
            return response()->json(['ok' => false], 401);
        }

        $keys = $request->input('keys', []);
        if (is_array($keys) && count($keys) > 0) {
            foreach ($keys as $k) {
                if (!empty($k)) {
                    DB::table('user_read_notifications')->updateOrInsert(
                        ['user_id' => $user->id, 'notification_key' => $k],
                        ['created_at' => now(), 'updated_at' => now()]
                    );
                }
            }
        }

        return response()->json(['ok' => true]);
    }
}
