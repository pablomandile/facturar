export type EstadoComprobante =
    | 'borrador'
    | 'pendiente'
    | 'autorizado'
    | 'rechazado'
    | 'error';

export type FilaComprobante = {
    id: number;
    /** "FC" o "NC". */
    tipo_corto: string;
    tipo: string;
    numero: string;
    /** Factura con una nota de crédito autorizada. */
    anulada: boolean;
    tiene_numero: boolean;
    fecha: string;
    receptor: string;
    total: string;
    estado: EstadoComprobante;
    estado_etiqueta: string;
};

export type ItemDelFormulario = {
    descripcion: string;
    cantidad: string;
    unidad: string | null;
    precio_unitario: string;
};

/** Lo que precarga el formulario: una factura guardada o una duplicada. */
export type ComprobanteBase = {
    punto_de_venta_id: number | null;
    cliente_id: number | null;
    concepto: number;
    fecha_emision: string;
    fecha_servicio_desde: string | null;
    fecha_servicio_hasta: string | null;
    fecha_vto_pago: string | null;
    observaciones: string | null;
    enviar_al_autorizar: boolean;
    items: ItemDelFormulario[];
};

export type ComprobanteEditable = ComprobanteBase & {
    id: number;
};

export type ObservacionArca = { codigo: number; mensaje: string };

/** Otro comprobante relacionado: la factura de una NC, o la NC de una factura. */
export type ReferenciaComprobante = {
    id: number;
    etiqueta: string;
    estado: EstadoComprobante;
};

export type ComprobanteDetalle = {
    id: number;
    tipo: string;
    numero: string;
    tiene_numero: boolean;
    estado: EstadoComprobante;
    estado_etiqueta: string;
    ambiente: string;
    concepto: string;
    fecha_emision: string;
    fecha_servicio_desde: string | null;
    fecha_servicio_hasta: string | null;
    fecha_vto_pago: string | null;
    receptor: {
        nombre: string;
        documento: string | null;
        condicion_iva: string;
        domicilio: string | null;
    };
    items: {
        descripcion: string;
        cantidad: string;
        unidad: string | null;
        precio_unitario: string;
        importe: string;
    }[];
    total: string;
    cae: string | null;
    cae_vencimiento: string | null;
    observaciones: string | null;
    respuesta_arca: {
        observaciones?: ObservacionArca[];
        errores?: ObservacionArca[];
        eventos?: ObservacionArca[];
        mensaje?: string;
    } | null;
    es_nota_de_credito: boolean;
    /** Hecha en la web de ARCA y registrada acá: sin PDF ni email. */
    emitido_fuera: boolean;
    /** En una nota de crédito: la factura que anula. */
    asociado: ReferenciaComprobante | null;
    /** En una factura: su nota de crédito, autorizada o en curso. */
    nota_de_credito: ReferenciaComprobante | null;
    /** La factura tiene una nota de crédito autorizada. */
    anulada: boolean;
};

export type EnvioPorEmail = {
    id: number;
    fecha: string | null;
    destinatarios: string[];
    con_copia: boolean;
    asunto: string | null;
    enviado: boolean;
};

/** Lo que necesita el diálogo "Enviar por email" de una factura autorizada. */
export type EmailDeFactura = {
    /** A quién va por defecto: el cliente, o la cuenta si es de homologación. */
    para: string;
    /** Homologación: solo se puede mandar al email de la cuenta. */
    solo_propio: boolean;
    propio: string;
    /** El asunto y el texto del emisor, ya completos con los datos de esta factura. */
    asunto: string;
    texto: string;
    envios: EnvioPorEmail[];
};

export type Opcion = { id: number; etiqueta: string };

/** Un cliente en el formulario de la factura, con su descripción habitual. */
export type OpcionCliente = Opcion & {
    plantilla: string | null;
    email: string | null;
};

export type OpcionConcepto = {
    value: number;
    etiqueta: string;
    con_servicios: boolean;
};
