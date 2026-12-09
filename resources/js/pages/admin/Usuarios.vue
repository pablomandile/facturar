<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import UsuarioController from '@/actions/App/Http/Controllers/Admin/UsuarioController';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { confirmar } from '@/lib/confirmar';
import { fechaYHora } from '@/lib/fechas';
import { cn } from '@/lib/utils';
import type { ResumenDeUso, UsoDeCuenta } from '@/types/admin';
import type { Paginado } from '@/types/clientes';

/*
 * Las cuentas registradas, si pueden usar la app y cuánto la usan. Solo
 * administradores (UserPolicy). Arranca en las pendientes si hay alguna; si
 * no, en todas. "Ver uso" lleva al detalle de cada cuenta.
 */

type Filtro = 'pendientes' | 'autorizadas' | 'todas';

type Cuenta = {
    id: number;
    nombre: string;
    email: string;
    creada_en: string | null;
    email_verificado: boolean;
    con_google: boolean;
    es_admin: boolean;
    autorizada: boolean;
    autorizada_en: string | null;
    emisor: { razon_social: string; cuit: string; ambiente: string } | null;
    ultima_actividad_en: string | null;
    uso: UsoDeCuenta;
};

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Cuentas y uso', href: UsuarioController.index() },
        ],
    },
});

const props = defineProps<{
    usuarios: Paginado<Cuenta>;
    busqueda: string;
    filtro: Filtro;
    pendientes: number;
    resumen: ResumenDeUso;
    diasActiva: number;
}>();

function enPlural(cantidad: number, singular: string, plural: string): string {
    return `${cantidad} ${cantidad === 1 ? singular : plural}`;
}

const filtros: { valor: Filtro; etiqueta: string }[] = [
    { valor: 'pendientes', etiqueta: 'Pendientes' },
    { valor: 'autorizadas', etiqueta: 'Autorizadas' },
    { valor: 'todas', etiqueta: 'Todas' },
];

const chip =
    'inline-flex shrink-0 items-center rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap';

function cuitConGuiones(cuit: string): string {
    return cuit.replace(/^(\d{2})(\d{8})(\d)$/, '$1-$2-$3');
}

function autorizar(cuenta: Cuenta): void {
    router.post(
        UsuarioController.autorizar.url(cuenta.id),
        {},
        { preserveScroll: true },
    );
}

function revocar(cuenta: Cuenta): void {
    confirmar({
        id: 'confirmar-revocar-cuenta',
        titulo: `¿Quitarle la autorización a ${cuenta.nombre}?`,
        descripcion:
            'No se borra nada: va a poder entrar solo para descargar sus datos, y la podés volver a autorizar.',
        accion: 'Quitar autorización',
        alConfirmar: () =>
            router.delete(UsuarioController.revocar.url(cuenta.id), {
                preserveScroll: true,
            }),
    });
}
</script>

<template>
    <Head title="Cuentas y uso" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-4 p-4">
        <header class="flex flex-wrap items-center gap-3">
            <h1 class="text-xl font-semibold tracking-tight">Cuentas y uso</h1>
            <p v-if="pendientes" class="text-sm text-muted-foreground">
                {{
                    pendientes === 1
                        ? '1 esperando autorización'
                        : `${pendientes} esperando autorización`
                }}
            </p>
        </header>

        <!-- Uso de la app: cantidades, nunca importes (EstadisticasDeUso). -->
        <dl
            class="grid grid-cols-2 gap-2 sm:grid-cols-4"
            aria-label="Uso de la app"
        >
            <div class="rounded-lg border bg-card p-3 shadow-sm">
                <dt class="text-xs text-muted-foreground">Cuentas</dt>
                <dd class="text-2xl font-semibold">{{ resumen.cuentas }}</dd>
                <dd class="text-xs text-muted-foreground">
                    {{
                        enPlural(resumen.pendientes, 'pendiente', 'pendientes')
                    }}
                </dd>
            </div>
            <div class="rounded-lg border bg-card p-3 shadow-sm">
                <dt class="text-xs text-muted-foreground">Activas</dt>
                <dd class="text-2xl font-semibold">{{ resumen.activas }}</dd>
                <dd class="text-xs text-muted-foreground">
                    en los últimos {{ diasActiva }} días
                </dd>
            </div>
            <div class="rounded-lg border bg-card p-3 shadow-sm">
                <dt class="text-xs text-muted-foreground">En producción</dt>
                <dd class="text-2xl font-semibold">
                    {{ resumen.en_produccion }}
                </dd>
                <dd class="text-xs text-muted-foreground">
                    {{
                        enPlural(
                            resumen.facturando_este_mes,
                            'facturó este mes',
                            'facturaron este mes',
                        )
                    }}
                </dd>
            </div>
            <div class="rounded-lg border bg-card p-3 shadow-sm">
                <dt class="text-xs text-muted-foreground">Facturas del mes</dt>
                <dd class="text-2xl font-semibold">
                    {{ resumen.facturas_del_mes }}
                </dd>
                <dd class="text-xs text-muted-foreground">
                    y {{ resumen.facturas_de_prueba_del_mes }} de prueba
                </dd>
            </div>
        </dl>

        <nav
            class="flex flex-wrap gap-1 rounded-lg bg-muted p-1 text-sm"
            aria-label="Filtrar cuentas"
        >
            <Link
                v-for="opcion in filtros"
                :key="opcion.valor"
                :href="
                    UsuarioController.index({
                        query: {
                            filtro: opcion.valor,
                            q: props.busqueda || undefined,
                        },
                    })
                "
                preserve-state
                :aria-current="filtro === opcion.valor ? 'page' : undefined"
                :class="
                    cn(
                        'flex-1 rounded-md px-3 py-1.5 text-center font-medium text-muted-foreground transition-colors hover:text-foreground',
                        filtro === opcion.valor &&
                            'bg-background text-foreground shadow-sm',
                    )
                "
            >
                {{ opcion.etiqueta }}
                <span
                    v-if="opcion.valor === 'pendientes' && pendientes"
                    class="ml-1 rounded-full bg-amber-100 px-1.5 text-xs text-amber-800 dark:bg-amber-500/15 dark:text-amber-300"
                    >{{ pendientes }}</span
                >
            </Link>
        </nav>

        <Form
            v-bind="UsuarioController.index.form()"
            class="flex gap-2"
            :options="{ preserveState: true }"
        >
            <input type="hidden" name="filtro" :value="filtro" />
            <Input
                name="q"
                type="search"
                :default-value="busqueda"
                placeholder="Buscar por nombre, email, razón social o CUIT"
                aria-label="Buscar cuentas"
            />
            <Button variant="outline" size="icon" aria-label="Buscar">
                <Search aria-hidden="true" />
            </Button>
        </Form>

        <p
            v-if="!usuarios.data.length"
            class="rounded-lg border p-6 text-center text-sm text-muted-foreground"
        >
            {{
                busqueda
                    ? 'No hay cuentas que coincidan con la búsqueda.'
                    : filtro === 'pendientes'
                      ? 'No hay cuentas esperando autorización.'
                      : 'No hay cuentas.'
            }}
        </p>

        <ul
            v-else
            class="divide-y overflow-hidden rounded-lg border bg-card shadow-sm [&>*:nth-child(even)]:bg-section-tint/50"
        >
            <li
                v-for="cuenta in usuarios.data"
                :key="cuenta.id"
                class="flex flex-wrap items-center gap-x-3 gap-y-2 p-3"
                data-test="cuenta"
            >
                <!-- En el celular ocupa todo el ancho y los botones bajan abajo. -->
                <div class="min-w-0 flex-1 basis-full sm:basis-0">
                    <p class="flex flex-wrap items-center gap-2">
                        <Link
                            :href="UsuarioController.show(cuenta.id)"
                            class="truncate font-medium underline-offset-4 hover:underline"
                            data-test="ver-cuenta"
                            >{{ cuenta.nombre }}</Link
                        >
                        <span
                            v-if="cuenta.es_admin"
                            :class="[chip, 'bg-primary/10 text-primary']"
                            >Administración</span
                        >
                        <span
                            v-else-if="cuenta.autorizada"
                            :class="[
                                chip,
                                'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300',
                            ]"
                            >Autorizada</span
                        >
                        <span
                            v-else
                            :class="[
                                chip,
                                'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300',
                            ]"
                            >Pendiente</span
                        >
                        <span
                            v-if="!cuenta.email_verificado"
                            :class="[chip, 'bg-muted text-muted-foreground']"
                            >Email sin verificar</span
                        >
                    </p>
                    <p class="truncate text-sm text-muted-foreground">
                        {{ cuenta.email }}
                        <template v-if="cuenta.con_google">
                            · con Google</template
                        >
                    </p>
                    <p
                        v-if="cuenta.emisor"
                        class="truncate text-sm text-muted-foreground"
                    >
                        {{ cuenta.emisor.razon_social }} · CUIT
                        {{ cuitConGuiones(cuenta.emisor.cuit) }} ·
                        {{ cuenta.emisor.ambiente }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Se registró el {{ fechaYHora(cuenta.creada_en) }}
                        <template
                            v-if="cuenta.autorizada_en && !cuenta.es_admin"
                        >
                            · autorizada el
                            {{ fechaYHora(cuenta.autorizada_en) }}</template
                        >
                    </p>
                    <p
                        class="text-xs text-muted-foreground"
                        data-test="uso-de-cuenta"
                    >
                        Último uso:
                        {{
                            cuenta.ultima_actividad_en
                                ? fechaYHora(cuenta.ultima_actividad_en)
                                : 'sin registro'
                        }}
                        ·
                        <template v-if="cuenta.uso.facturas">
                            {{
                                enPlural(
                                    cuenta.uso.facturas,
                                    'factura autorizada',
                                    'facturas autorizadas',
                                )
                            }}
                            ({{ cuenta.uso.facturas_del_mes }} este mes)
                        </template>
                        <template v-else>sin facturas</template>
                    </p>
                </div>
                <div class="flex gap-1">
                    <Button variant="outline" size="sm" as-child>
                        <Link
                            :href="UsuarioController.show(cuenta.id)"
                            data-test="ver-uso"
                            >Ver uso</Link
                        >
                    </Button>
                    <Button
                        v-if="!cuenta.es_admin && !cuenta.autorizada"
                        size="sm"
                        data-test="autorizar"
                        @click="autorizar(cuenta)"
                    >
                        Autorizar
                    </Button>
                    <Button
                        v-else-if="!cuenta.es_admin"
                        variant="ghost"
                        size="sm"
                        data-test="revocar"
                        @click="revocar(cuenta)"
                    >
                        Quitar autorización
                    </Button>
                </div>
            </li>
        </ul>

        <nav
            v-if="usuarios.last_page > 1"
            class="flex items-center justify-between text-sm"
            aria-label="Páginas"
        >
            <Link
                v-if="usuarios.prev_page_url"
                :href="usuarios.prev_page_url"
                preserve-scroll
                class="underline underline-offset-4"
                >Anterior</Link
            >
            <span v-else />
            <span class="text-muted-foreground"
                >Página {{ usuarios.current_page }} de
                {{ usuarios.last_page }}</span
            >
            <Link
                v-if="usuarios.next_page_url"
                :href="usuarios.next_page_url"
                preserve-scroll
                class="underline underline-offset-4"
                >Siguiente</Link
            >
            <span v-else />
        </nav>
    </div>
</template>
