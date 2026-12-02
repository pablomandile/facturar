import { toast } from 'vue-sonner';

/*
 * Confirmación en un toast, en lugar del confirm() del navegador: todo aviso
 * de la app va en un toast. Lleva el botón de la acción y uno para cancelar,
 * y no se cierra solo, así nada depende de leerlo a tiempo. El `id` fijo
 * evita apilar dos confirmaciones iguales si se toca el botón dos veces.
 */
export function confirmar(opciones: {
    id: string;
    titulo: string;
    descripcion?: string;
    accion: string;
    alConfirmar: () => void;
}): void {
    toast.warning(opciones.titulo, {
        id: opciones.id,
        description: opciones.descripcion,
        duration: Infinity,
        action: { label: opciones.accion, onClick: opciones.alConfirmar },
        cancel: { label: 'Cancelar', onClick: () => undefined },
    });
}
