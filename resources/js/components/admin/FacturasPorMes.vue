<script setup lang="ts">
import { computed } from 'vue';
import type { FacturasDelMes } from '@/types/admin';

/*
 * Columnas de facturas autorizadas por mes. Una sola serie, así que sin
 * leyenda: el título de la sección dice qué es. Columnas finas (24 px como
 * mucho) con la punta redondeada y la base recta, valor escrito solo en el
 * máximo y en el mes en curso; el resto, en el globo al pasar el mouse y en
 * la tabla para lectores de pantalla (el dibujo queda oculto para ellos).
 */

const props = defineProps<{ meses: FacturasDelMes[] }>();

const NOMBRE_CORTO = new Intl.DateTimeFormat('es-AR', {
    month: 'short',
    timeZone: 'UTC',
});
const NOMBRE_LARGO = new Intl.DateTimeFormat('es-AR', {
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
});

function fecha(mes: string): Date {
    return new Date(`${mes}-01T00:00:00Z`);
}

function corto(mes: string): string {
    return NOMBRE_CORTO.format(fecha(mes)).replace('.', '');
}

function largo(mes: string): string {
    return NOMBRE_LARGO.format(fecha(mes));
}

function facturas(cantidad: number): string {
    return cantidad === 1 ? '1 factura' : `${cantidad} facturas`;
}

const maximo = computed(() =>
    Math.max(0, ...props.meses.map((m) => m.cantidad)),
);

// El índice de la primera columna con el máximo: se rotula una sola.
const indiceDelMaximo = computed(() =>
    props.meses.findIndex((m) => m.cantidad === maximo.value),
);

function rotulada(indice: number): boolean {
    const cantidad = props.meses[indice].cantidad;

    return (
        cantidad > 0 &&
        (indice === indiceDelMaximo.value || indice === props.meses.length - 1)
    );
}

function alto(cantidad: number): string {
    return maximo.value === 0 ? '0%' : `${(cantidad / maximo.value) * 100}%`;
}
</script>

<template>
    <div>
        <p
            v-if="maximo === 0"
            class="py-6 text-center text-sm text-muted-foreground"
        >
            No autorizó facturas en estos meses.
        </p>

        <div v-else aria-hidden="true">
            <!-- Lugar arriba para el valor de la columna más alta. -->
            <div class="flex h-36 items-end gap-0.5 border-b pt-5">
                <div
                    v-for="(mes, indice) in meses"
                    :key="mes.mes"
                    class="group relative flex h-full flex-1 items-end justify-center"
                >
                    <div
                        class="relative w-full max-w-6 rounded-t-[4px] bg-primary transition-opacity group-hover:opacity-80"
                        :style="{ height: alto(mes.cantidad) }"
                    >
                        <span
                            v-if="rotulada(indice)"
                            class="absolute -top-5 left-1/2 -translate-x-1/2 text-xs font-medium text-foreground tabular-nums"
                            >{{ mes.cantidad }}</span
                        >
                    </div>
                    <span
                        class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 hidden -translate-x-1/2 rounded-md border bg-popover px-2 py-1 text-xs whitespace-nowrap text-popover-foreground shadow-sm group-hover:block"
                    >
                        {{ largo(mes.mes) }}:
                        <strong>{{ facturas(mes.cantidad) }}</strong>
                    </span>
                </div>
            </div>
            <div class="mt-1 flex gap-0.5">
                <span
                    v-for="mes in meses"
                    :key="mes.mes"
                    class="flex-1 text-center text-[0.625rem] text-muted-foreground"
                    >{{ corto(mes.mes) }}</span
                >
            </div>
        </div>

        <table class="sr-only">
            <caption>
                Facturas autorizadas por mes
            </caption>
            <thead>
                <tr>
                    <th scope="col">Mes</th>
                    <th scope="col">Facturas</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="mes in meses" :key="mes.mes">
                    <th scope="row">{{ largo(mes.mes) }}</th>
                    <td>{{ mes.cantidad }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
