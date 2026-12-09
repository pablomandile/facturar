<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import UsuarioController from '@/actions/App/Http/Controllers/Admin/UsuarioController';
import FacturasPorMes from '@/components/admin/FacturasPorMes.vue';
import Seccion from '@/components/Seccion.vue';
import { fechaCorta, fechaYHora } from '@/lib/fechas';
import type { EstadisticasDeCuenta } from '@/types/admin';

/*
 * El uso de una cuenta, para el panel de administración: cómo la tiene
 * configurada y cuánto factura. Cantidades, nunca importes ni receptores
 * (EstadisticasDeUso).
 */

const props = defineProps<{
    usuario: {
        id: number;
        nombre: string;
        email: string;
        es_admin: boolean;
        autorizada: boolean;
        emisor: { razon_social: string; cuit: string } | null;
    };
    estadisticas: EstadisticasDeCuenta;
    diasActiva: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Cuentas y uso', href: UsuarioController.index() },
        ],
    },
});

const cuenta = props.estadisticas.cuenta;

function siNo(valor: boolean): string {
    return valor ? 'Sí' : 'No';
}

function certificado(): string {
    const config = props.estadisticas.configuracion;

    if (!config?.certificado_vence) {
        return 'Sin certificado vigente';
    }

    const dias = config.certificado_dias ?? 0;

    return `Vigente hasta el ${fechaCorta(config.certificado_vence)} (${dias === 1 ? 'queda 1 día' : `quedan ${dias} días`})`;
}
</script>

<template>
    <Head :title="usuario.nombre" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-4 p-4">
        <header class="flex flex-col gap-1">
            <Link
                :href="UsuarioController.index({ query: { filtro: 'todas' } })"
                class="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
            >
                <ArrowLeft class="size-4" aria-hidden="true" /> Cuentas y uso
            </Link>
            <h1 class="text-xl font-semibold tracking-tight">
                {{ usuario.nombre }}
            </h1>
            <p class="text-sm break-all text-muted-foreground">
                {{ usuario.email }}
                <template v-if="usuario.emisor">
                    · {{ usuario.emisor.razon_social }} · CUIT
                    {{ usuario.emisor.cuit }}</template
                >
            </p>
        </header>

        <Seccion titulo="Cuenta">
            <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-muted-foreground">Estado</dt>
                    <dd>
                        {{
                            usuario.es_admin
                                ? 'Administración'
                                : usuario.autorizada
                                  ? 'Autorizada'
                                  : 'Pendiente de autorización'
                        }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Último uso</dt>
                    <dd data-test="ultimo-uso">
                        {{
                            cuenta.ultima_actividad_en
                                ? fechaYHora(cuenta.ultima_actividad_en)
                                : 'Sin registro'
                        }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Se registró</dt>
                    <dd>{{ fechaYHora(cuenta.creada_en) }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Autorizada</dt>
                    <dd>
                        {{
                            cuenta.autorizada_en
                                ? fechaYHora(cuenta.autorizada_en)
                                : '—'
                        }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Cómo entra</dt>
                    <dd>
                        {{
                            [
                                cuenta.con_contrasena ? 'Contraseña' : null,
                                cuenta.con_google ? 'Google' : null,
                            ]
                                .filter(Boolean)
                                .join(' y ')
                        }}
                        <template v-if="!cuenta.email_verificado">
                            · email sin verificar</template
                        >
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">
                        Verificación en dos pasos
                    </dt>
                    <dd>{{ siNo(cuenta.dos_pasos) }}</dd>
                </div>
            </dl>
        </Seccion>

        <p
            v-if="!estadisticas.configuracion"
            class="rounded-lg border p-6 text-center text-sm text-muted-foreground"
        >
            Todavía no cargó los datos fiscales: no puede facturar.
        </p>

        <template v-else>
            <Seccion titulo="Configuración" tenue>
                <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-muted-foreground">Ambiente</dt>
                        <dd>{{ estadisticas.configuracion.ambiente }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            Puntos de venta activos
                        </dt>
                        <dd>
                            {{ estadisticas.configuracion.puntos_de_venta }}
                        </dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-muted-foreground">Certificado</dt>
                        <dd>{{ certificado() }}</dd>
                    </div>
                </dl>
            </Seccion>

            <Seccion
                v-if="estadisticas.uso"
                :titulo="`Facturas por mes · ${estadisticas.uso.por_mes.ambiente}`"
            >
                <FacturasPorMes :meses="estadisticas.uso.por_mes.meses" />
            </Seccion>

            <Seccion v-if="estadisticas.uso" titulo="Comprobantes" tenue>
                <table class="w-full text-sm" data-test="comprobantes">
                    <thead>
                        <tr class="text-left text-muted-foreground">
                            <th scope="col" class="pb-2 font-normal" />
                            <th
                                scope="col"
                                class="pb-2 pl-3 text-right font-normal"
                            >
                                Producción
                            </th>
                            <th
                                scope="col"
                                class="pb-2 pl-3 text-right font-normal"
                            >
                                Homologación
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="fila in estadisticas.uso.comprobantes"
                            :key="fila.clave"
                        >
                            <th
                                scope="row"
                                class="py-1.5 text-left font-normal"
                            >
                                {{ fila.etiqueta }}
                            </th>
                            <td class="py-1.5 pl-3 text-right tabular-nums">
                                {{ fila.produccion }}
                            </td>
                            <td class="py-1.5 pl-3 text-right tabular-nums">
                                {{ fila.homologacion }}
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p class="mt-3 text-xs text-muted-foreground">
                    <template v-if="estadisticas.uso.primera_factura_en">
                        Primera factura autorizada el
                        {{ fechaYHora(estadisticas.uso.primera_factura_en) }};
                        la última, el
                        {{ fechaYHora(estadisticas.uso.ultima_factura_en) }}
                    </template>
                    <template v-else>Todavía no autorizó facturas.</template>
                </p>
            </Seccion>

            <Seccion v-if="estadisticas.uso" titulo="Actividad">
                <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-3">
                    <div>
                        <dt class="text-muted-foreground">Clientes</dt>
                        <dd class="text-lg font-semibold">
                            {{ estadisticas.uso.clientes }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Emails enviados</dt>
                        <dd class="text-lg font-semibold">
                            {{ estadisticas.uso.emails_enviados }}
                        </dd>
                        <dd
                            v-if="estadisticas.uso.emails_fallidos"
                            class="text-xs text-muted-foreground"
                        >
                            y {{ estadisticas.uso.emails_fallidos }} que no
                            salieron
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            Pedidos a ARCA ({{ diasActiva }} días)
                        </dt>
                        <dd class="text-lg font-semibold">
                            {{ estadisticas.uso.llamadas_arca }}
                        </dd>
                        <dd
                            v-if="estadisticas.uso.llamadas_arca_con_error"
                            class="text-xs text-muted-foreground"
                        >
                            {{ estadisticas.uso.llamadas_arca_con_error }} con
                            error
                        </dd>
                    </div>
                </dl>
            </Seccion>
        </template>
    </div>
</template>
