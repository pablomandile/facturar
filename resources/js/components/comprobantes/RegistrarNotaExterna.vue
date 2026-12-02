<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { ref } from 'vue';
import ComprobanteController from '@/actions/App/Http/Controllers/ComprobanteController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/*
 * "Registrar una hecha en ARCA": la nota de crédito que anuló esta factura se
 * hizo en la web de ARCA (Comprobantes en línea). No se manda nada a ARCA: se
 * cargan los datos del comprobante y la factura queda anulada en la app.
 */
const props = defineProps<{
    facturaId: number;
    /** Fecha de la factura: la nota no puede ser anterior. */
    desde: string;
    hoy: string;
}>();

const abierto = ref(false);
</script>

<template>
    <Button
        variant="outline"
        data-test="registrar-nota-externa"
        @click="abierto = true"
    >
        Registrar una hecha en ARCA
    </Button>

    <Dialog v-model:open="abierto">
        <DialogContent class="max-h-[90svh] overflow-y-auto sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Nota de crédito hecha en ARCA</DialogTitle>
                <DialogDescription>
                    Si ya anulaste esta factura desde la web de ARCA, cargá los
                    datos de esa nota de crédito. No se emite nada: queda
                    registrada y la factura pasa a verse anulada.
                </DialogDescription>
            </DialogHeader>

            <Form
                v-bind="
                    ComprobanteController.registrarNotaExterna.form(
                        props.facturaId,
                    )
                "
                v-slot="{ errors, processing }"
                class="grid gap-4"
                @success="abierto = false"
            >
                <div class="grid grid-cols-2 gap-3">
                    <div class="grid gap-2">
                        <Label for="nota_punto_de_venta">Punto de venta</Label>
                        <Input
                            id="nota_punto_de_venta"
                            name="punto_de_venta"
                            inputmode="numeric"
                            placeholder="2"
                            required
                        />
                        <InputError :message="errors.punto_de_venta" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="nota_numero">Número</Label>
                        <Input
                            id="nota_numero"
                            name="numero"
                            inputmode="numeric"
                            placeholder="15"
                            required
                        />
                        <InputError :message="errors.numero" />
                    </div>
                </div>
                <div class="grid gap-2">
                    <Label for="nota_fecha">Fecha</Label>
                    <Input
                        id="nota_fecha"
                        name="fecha"
                        type="date"
                        :min="props.desde"
                        :max="props.hoy"
                        :default-value="props.hoy"
                        required
                    />
                    <InputError :message="errors.fecha" />
                </div>
                <div class="grid gap-2">
                    <Label for="nota_cae">CAE</Label>
                    <Input
                        id="nota_cae"
                        name="cae"
                        inputmode="numeric"
                        maxlength="14"
                        placeholder="14 dígitos"
                        required
                    />
                    <InputError :message="errors.cae" />
                </div>

                <div class="flex flex-wrap justify-end gap-2">
                    <Button
                        type="button"
                        variant="ghost"
                        @click="abierto = false"
                    >
                        Cancelar
                    </Button>
                    <Button
                        :disabled="processing"
                        data-test="confirmar-nota-externa"
                    >
                        {{ processing ? 'Registrando…' : 'Registrar' }}
                    </Button>
                </div>
            </Form>
        </DialogContent>
    </Dialog>
</template>
