/** Lo que muestra cada fila del panel de cuentas. Cantidades, nunca importes. */
export type UsoDeCuenta = {
    facturas: number;
    facturas_del_mes: number;
    ultima_factura_en: string | null;
};

export type ResumenDeUso = {
    cuentas: number;
    pendientes: number;
    /** Usaron la app en los últimos `diasActiva` días. */
    activas: number;
    en_produccion: number;
    /** Facturas autorizadas en producción en el mes fiscal en curso. */
    facturas_del_mes: number;
    facturando_este_mes: number;
    facturas_de_prueba_del_mes: number;
};

export type FilaDeComprobantes = {
    clave: string;
    etiqueta: string;
    produccion: number;
    homologacion: number;
};

export type FacturasDelMes = {
    /** "2026-12" */
    mes: string;
    cantidad: number;
};

export type EstadisticasDeCuenta = {
    cuenta: {
        creada_en: string | null;
        autorizada_en: string | null;
        ultima_actividad_en: string | null;
        email_verificado: boolean;
        con_google: boolean;
        con_contrasena: boolean;
        dos_pasos: boolean;
    };
    /** Null si todavía no cargó los datos fiscales. */
    configuracion: {
        ambiente: string;
        en_produccion: boolean;
        certificado_vence: string | null;
        certificado_dias: number | null;
        puntos_de_venta: number;
    } | null;
    uso: {
        comprobantes: FilaDeComprobantes[];
        primera_factura_en: string | null;
        ultima_factura_en: string | null;
        clientes: number;
        emails_enviados: number;
        emails_fallidos: number;
        llamadas_arca: number;
        llamadas_arca_con_error: number;
        por_mes: { ambiente: string; meses: FacturasDelMes[] };
    } | null;
};
