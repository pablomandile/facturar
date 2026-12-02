<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import ComprobanteController from '@/actions/App/Http/Controllers/ComprobanteController';
import ComprobantePdfController from '@/actions/App/Http/Controllers/ComprobantePdfController';
import EnviarPorEmail from '@/components/comprobantes/EnviarPorEmail.vue';
import EstadoBadge from '@/components/comprobantes/EstadoBadge.vue';
import RegistrarNotaExterna from '@/components/comprobantes/RegistrarNotaExterna.vue';
import { Button } from '@/components/ui/button';
import Seccion from '@/components/Seccion.vue';
import { fechaCorta, fechaYHora } from '@/lib/fechas';
import type { ComprobanteDetalle, EmailDeFactura } from '@/types/comprobantes';

const props = defineProps<{
    comprobante: ComprobanteDetalle;
    puede: {
        editar: boolean;
        emitir: boolean;
        borrar: boolean;
        enviar: boolean;
        duplicar: boolean;
        anular: boolean;
    };
    /** Solo en una autorizada: el diálogo de envío y el historial. */
    email: EmailDeFactura | null;
    /** Hoy, en fecha fiscal: tope de la nota hecha en ARCA. */
    hoy: string;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Facturas', href: ComprobanteController.index() },
        ],
    },
});

function borrar(): void {
    const pregunta = props.comprobante.es_nota_de_credito
        ? '¿Borrar esta nota de crédito? La factura queda sin anular.'
        : '¿Borrar este borrador?';

    router.delete(ComprobanteController.destroy.url(props.comprobante.id), {
        onBefore: () => confirm(pregunta),
    });
}

/*
 * Anular: arma la nota de crédito C por el total y la emite en el mismo paso.
 * Si ya había una rechazada o con error, la vuelve a emitir.
 *
 * La confirmación va en un toast (como todo aviso de la app), con el botón
 * para emitir y otro para cancelar. No se cierra solo: emitir en ARCA no se
 * deshace, así que no puede depender de leerlo a tiempo. El `id` fijo evita
 * apilar dos confirmaciones si se toca el botón dos veces.
 */
const anulando = ref(false);

function anular(): void {
    toast.warning(`¿Anular la factura ${props.comprobante.numero}?`, {
        id: 'confirmar-anular',
        description: `Se emite en ARCA una nota de crédito C por $ ${props.comprobante.total}. No se puede deshacer.`,
        duration: Infinity,
        action: {
            label: 'Emitir nota de crédito',
            onClick: () =>
                router.post(
                    ComprobanteController.anular.url(props.comprobante.id),
                    {},
                    {
                        onStart: () => (anulando.value = true),
                        onFinish: () => (anulando.value = false),
                    },
                ),
        },
        cancel: { label: 'Cancelar', onClick: () => undefined },
    });
}
</script>

<template>
    <Head :title="`${comprobante.tipo} ${comprobante.numero}`" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-4 p-4">
        <header class="flex flex-wrap items-center gap-2">
            <h1 class="text-xl font-semibold tracking-tight">
                {{ comprobante.tipo }}
                <span class="font-mono">{{ comprobante.numero }}</span>
            </h1>
            <EstadoBadge
                :estado="comprobante.estado"
                :etiqueta="comprobante.estado_etiqueta"
            />
            <span class="text-sm text-muted-foreground">{{
                comprobante.ambiente
            }}</span>
        </header>

        <p
            v-if="comprobante.asociado"
            class="rounded-lg border p-4 text-sm"
            data-test="aviso-asociado"
        >
            Anula la
            <Link
                :href="ComprobanteController.show(comprobante.asociado.id)"
                class="font-medium underline underline-offset-4"
                >{{ comprobante.asociado.etiqueta }}</Link
            >.
            <template v-if="comprobante.emitido_fuera">
                Se hizo en la web de ARCA y acá solo está registrada: el PDF lo
                descargás desde ARCA.
            </template>
        </p>
        <p
            v-else-if="comprobante.anulada && comprobante.nota_de_credito"
            class="rounded-lg border border-amber-600/40 p-4 text-sm"
            data-test="aviso-anulada"
        >
            <span class="font-medium">Anulada</span> por la
            <Link
                :href="
                    ComprobanteController.show(comprobante.nota_de_credito.id)
                "
                class="font-medium underline underline-offset-4"
                >{{ comprobante.nota_de_credito.etiqueta }}</Link
            >.
        </p>
        <p
            v-else-if="comprobante.nota_de_credito"
            class="rounded-lg border p-4 text-sm"
            data-test="aviso-nota-en-curso"
        >
            Tiene una nota de crédito sin autorizar:
            <Link
                :href="
                    ComprobanteController.show(comprobante.nota_de_credito.id)
                "
                class="font-medium underline underline-offset-4"
                >verla</Link
            >.
        </p>

        <section
            v-if="comprobante.estado === 'autorizado'"
            class="rounded-lg border border-green-600/40 p-4"
        >
            <p class="text-sm text-muted-foreground">CAE</p>
            <p class="font-mono text-lg">{{ comprobante.cae }}</p>
            <p class="text-sm text-muted-foreground">
                Vence el {{ fechaCorta(comprobante.cae_vencimiento) }}
            </p>
        </section>

        <section
            v-if="
                comprobante.respuesta_arca &&
                comprobante.estado !== 'autorizado'
            "
            class="space-y-1 rounded-lg border border-destructive/50 p-4 text-sm"
            aria-live="polite"
        >
            <p class="font-medium">Lo que contestó ARCA</p>
            <p v-if="comprobante.respuesta_arca.mensaje">
                {{ comprobante.respuesta_arca.mensaje }}
            </p>
            <ul class="list-inside list-disc">
                <li
                    v-for="obs in [
                        ...(comprobante.respuesta_arca.observaciones ?? []),
                        ...(comprobante.respuesta_arca.errores ?? []),
                    ]"
                    :key="obs.codigo"
                >
                    {{ obs.mensaje }}
                    <span class="text-muted-foreground"
                        >({{ obs.codigo }})</span
                    >
                </li>
            </ul>
        </section>

        <p
            v-if="comprobante.estado === 'pendiente'"
            class="rounded-lg border p-4 text-sm"
        >
            Se mandó a ARCA y no llegó la respuesta. Lo estamos verificando: en
            unos minutos queda autorizada o con error.
        </p>

        <Seccion titulo="Receptor" clase-cuerpo="space-y-1 text-sm">
            <p class="font-medium">{{ comprobante.receptor.nombre }}</p>
            <p v-if="comprobante.receptor.documento">
                {{ comprobante.receptor.documento }}
            </p>
            <p class="text-muted-foreground">
                {{ comprobante.receptor.condicion_iva }}
            </p>
            <p v-if="comprobante.receptor.domicilio">
                {{ comprobante.receptor.domicilio }}
            </p>
        </Seccion>

        <Seccion titulo="Detalle" tenue clase-cuerpo="space-y-3 text-sm">
            <dl class="grid grid-cols-2 gap-x-4 gap-y-1">
                <dt class="text-muted-foreground">Fecha</dt>
                <dd>{{ fechaCorta(comprobante.fecha_emision) }}</dd>
                <dt class="text-muted-foreground">Concepto</dt>
                <dd>{{ comprobante.concepto }}</dd>
                <template v-if="comprobante.fecha_servicio_desde">
                    <dt class="text-muted-foreground">Período</dt>
                    <dd>
                        {{ fechaCorta(comprobante.fecha_servicio_desde) }}
                        al
                        {{ fechaCorta(comprobante.fecha_servicio_hasta) }}
                    </dd>
                    <dt class="text-muted-foreground">Vence el pago</dt>
                    <dd>{{ fechaCorta(comprobante.fecha_vto_pago) }}</dd>
                </template>
            </dl>

            <ul class="divide-y border-y">
                <!--
                    En el celular, la descripción a todo el ancho y debajo la
                    cantidad y el importe: en una sola fila, la descripción
                    quedaba en una columna finita, cortada sílaba por sílaba.
                -->
                <li
                    v-for="(item, i) in comprobante.items"
                    :key="i"
                    class="grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 py-2 sm:grid-cols-[1fr_auto_7rem]"
                    data-test="item-detalle"
                >
                    <span
                        class="col-span-2 min-w-0 wrap-break-word whitespace-pre-line sm:col-span-1"
                        >{{ item.descripcion }}</span
                    >
                    <span class="text-muted-foreground tabular-nums"
                        >{{ item.cantidad }} × $
                        {{ item.precio_unitario }}</span
                    >
                    <span class="text-right tabular-nums"
                        >$ {{ item.importe }}</span
                    >
                </li>
            </ul>

            <p class="text-right text-lg font-semibold tabular-nums">
                Total $ {{ comprobante.total }}
            </p>
            <p v-if="comprobante.observaciones" class="text-muted-foreground">
                {{ comprobante.observaciones }}
            </p>
        </Seccion>

        <Seccion
            v-if="email && email.envios.length"
            titulo="Envíos por email"
            clase-cuerpo="p-0 sm:p-0"
        >
            <ul
                class="divide-y text-sm [&>*:nth-child(even)]:bg-section-tint/50"
                data-test="envios"
            >
                <li
                    v-for="envio in email.envios"
                    :key="envio.id"
                    class="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2.5"
                >
                    <span
                        class="rounded-full px-2 py-0.5 text-xs font-medium"
                        :class="
                            envio.enviado
                                ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300'
                                : 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300'
                        "
                        >{{ envio.enviado ? 'Enviada' : 'No salió' }}</span
                    >
                    <span class="min-w-0 flex-1 wrap-anywhere">
                        {{ envio.destinatarios.join(', ') }}
                        <span
                            v-if="envio.con_copia"
                            class="text-muted-foreground"
                            >(con copia a vos)</span
                        >
                    </span>
                    <!-- En el celular, en su línea: si no, partía el email al medio. -->
                    <span
                        class="basis-full text-xs text-muted-foreground tabular-nums sm:basis-auto sm:text-sm"
                        >{{ fechaYHora(envio.fecha) }}</span
                    >
                </li>
            </ul>
        </Seccion>

        <div class="flex flex-wrap gap-2">
            <Button
                v-if="
                    comprobante.estado === 'autorizado' &&
                    !comprobante.emitido_fuera
                "
                as-child
            >
                <a
                    :href="ComprobantePdfController.show.url(comprobante.id)"
                    download
                    data-test="descargar-pdf"
                    >Descargar PDF</a
                >
            </Button>
            <EnviarPorEmail
                v-if="puede.enviar && email"
                :comprobante-id="comprobante.id"
                :email="email"
            />
            <Form
                v-if="puede.emitir"
                v-bind="ComprobanteController.emitir.form(comprobante.id)"
                v-slot="{ processing }"
            >
                <Button :disabled="processing" data-test="emitir">
                    {{ processing ? 'Pidiendo el CAE…' : 'Emitir' }}
                </Button>
            </Form>
            <Button v-if="puede.editar" variant="outline" as-child>
                <Link :href="ComprobanteController.edit(comprobante.id)"
                    >Editar</Link
                >
            </Button>
            <!-- Una factura nueva a partir de esta: la del mes que viene. -->
            <Button v-if="puede.duplicar" variant="outline" as-child>
                <Link
                    :href="ComprobanteController.duplicar(comprobante.id)"
                    data-test="duplicar"
                    >Duplicar</Link
                >
            </Button>
            <Button
                v-if="puede.anular"
                variant="outline"
                :disabled="anulando"
                data-test="anular"
                @click="anular"
            >
                {{
                    anulando ? 'Pidiendo el CAE…' : 'Anular con nota de crédito'
                }}
            </Button>
            <RegistrarNotaExterna
                v-if="puede.anular"
                :factura-id="comprobante.id"
                :desde="comprobante.fecha_emision"
                :hoy="hoy"
            />
            <Button v-if="puede.borrar" variant="ghost" @click="borrar">
                Borrar
            </Button>
        </div>
    </div>
</template>
