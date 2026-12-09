<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import ExportacionController from '@/actions/App/Http/Controllers/ExportacionController';
import { logout } from '@/routes';
import { edit as perfil } from '@/routes/profile';

/*
 * La muestra RequiereAutorizacion a una cuenta que un administrador todavía
 * no autorizó, o a la que se le quitó la autorización. Igual puede cuidar su
 * cuenta, llevarse sus datos, borrarla o salir.
 */

defineProps<{
    email: string;
}>();

defineOptions({
    layout: {
        title: 'Tu cuenta está en revisión',
        description: 'Todavía no está habilitada para facturar',
    },
});
</script>

<template>
    <Head title="Cuenta en revisión" />

    <div class="flex flex-col gap-6 text-sm text-pretty">
        <p>
            Para usar FacturAR, un administrador tiene que autorizar tu cuenta.
            Cuando lo haga te vamos a avisar a <strong>{{ email }}</strong
            >.
        </p>

        <p class="text-muted-foreground">
            Mientras tanto podés revisar tu
            <Link
                :href="perfil()"
                class="underline underline-offset-4 hover:text-foreground"
                >perfil y configuración</Link
            >,
            <a
                :href="ExportacionController.datos.url()"
                class="underline underline-offset-4 hover:text-foreground"
                >descargar tus datos</a
            >
            o
            <Link
                :href="logout()"
                as="button"
                class="underline underline-offset-4 hover:text-foreground"
                >salir</Link
            >.
        </p>
    </div>
</template>
