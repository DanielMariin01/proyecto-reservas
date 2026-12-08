import axios, { AxiosError } from 'axios';
import type {
    CitaCreada,
    DatosDelCliente,
    DatosDelClienteCompra,
    ErrorReserva,
    HoraDisponible,
    ItemCarrito,
    PedidoCreado,
    Producto,
    Profesional,
    Servicio,
} from '@/tipos';

export class ErrorDeReservaPublica extends Error {
    horasCercanas: string[];

    constructor(mensaje: string, horasCercanas: string[]) {
        super(mensaje);
        this.horasCercanas = horasCercanas;
    }
}

export function esErrorDeReservaPublica(error: unknown): error is ErrorDeReservaPublica {
    return error instanceof ErrorDeReservaPublica;
}

const SEGUNDOS_DE_ESPERA_POR_DEFECTO = 60;

export class ErrorDeLimiteDeIntentos extends Error {
    constructor(public segundosRestantes: number) {
        super('Demasiados intentos, espera un momento.');
    }
}

export function esErrorDeLimiteDeIntentos(error: unknown): error is ErrorDeLimiteDeIntentos {
    return error instanceof ErrorDeLimiteDeIntentos;
}

function segundosRestantesDe429(error: AxiosError): number {
    const segundos = Number(error.response?.headers['retry-after']);

    return Number.isFinite(segundos) && segundos > 0 ? segundos : SEGUNDOS_DE_ESPERA_POR_DEFECTO;
}

export async function obtenerServicios(slug: string): Promise<Servicio[]> {
    const respuesta = await axios.get<{ data: Servicio[] }>(`/api/publico/${slug}/servicios`);

    return respuesta.data.data;
}

export async function obtenerProductos(slug: string): Promise<Producto[]> {
    const respuesta = await axios.get<{ data: Producto[] }>(`/api/publico/${slug}/productos`);

    return respuesta.data.data;
}

export class ErrorDePedidoPublico extends Error {}

export function esErrorDePedidoPublico(error: unknown): error is ErrorDePedidoPublico {
    return error instanceof ErrorDePedidoPublico;
}

export async function crearPedido(slug: string, carrito: ItemCarrito[], datosDelCliente: DatosDelClienteCompra): Promise<PedidoCreado> {
    try {
        const respuesta = await axios.post<{ data: PedidoCreado }>(`/api/publico/${slug}/pedidos`, {
            items: carrito.map((item) => ({ producto_id: item.producto.id, cantidad: item.cantidad })),
            nombre: datosDelCliente.nombre,
            celular: datosDelCliente.celular,
            correo: datosDelCliente.correo || undefined,
            nota: datosDelCliente.nota || undefined,
            tipo_entrega: datosDelCliente.tipoEntrega,
            barrio: datosDelCliente.barrio || undefined,
            autorizacion_datos: datosDelCliente.autorizacionDatos,
        });

        return respuesta.data.data;
    } catch (error) {
        if (error instanceof AxiosError && error.response?.status === 422) {
            const datos = error.response.data as { mensaje?: string; errors?: Record<string, string[]> };
            const primerError = datos.errors ? Object.values(datos.errors)[0]?.[0] : undefined;

            throw new ErrorDePedidoPublico(datos.mensaje ?? primerError ?? 'No se pudo crear el pedido.');
        }

        if (error instanceof AxiosError && error.response?.status === 429) {
            throw new ErrorDeLimiteDeIntentos(segundosRestantesDe429(error));
        }

        throw error;
    }
}

export async function obtenerProfesionales(slug: string, serviciosIds: number[]): Promise<Profesional[]> {
    const respuesta = await axios.get<{ data: Profesional[] }>(`/api/publico/${slug}/profesionales`);

    return respuesta.data.data.filter((profesional) => serviciosIds.every((id) => profesional.servicios.includes(id)));
}

export async function obtenerTodosLosProfesionales(slug: string): Promise<Profesional[]> {
    const respuesta = await axios.get<{ data: Profesional[] }>(`/api/publico/${slug}/profesionales`);

    return respuesta.data.data;
}

export async function obtenerDiasConDisponibilidad(
    slug: string,
    serviciosIds: number[],
    profesionalId: number | null,
    mes: string,
): Promise<string[]> {
    const respuesta = await axios.get<{ dias: string[] }>(`/api/publico/${slug}/disponibilidad`, {
        params: { servicios: serviciosIds, profesional: profesionalId ?? undefined, mes },
    });

    return respuesta.data.dias;
}

export async function obtenerHorasDisponibles(
    slug: string,
    serviciosIds: number[],
    profesionalId: number | null,
    fecha: string,
): Promise<HoraDisponible[]> {
    const respuesta = await axios.get<{ data: HoraDisponible[] }>(`/api/publico/${slug}/disponibilidad`, {
        params: { servicios: serviciosIds, profesional: profesionalId ?? undefined, fecha },
    });

    return respuesta.data.data;
}

export async function crearReserva(
    slug: string,
    serviciosIds: number[],
    profesionalId: number | null,
    inicio: string,
    datosDelCliente: DatosDelCliente,
): Promise<CitaCreada> {
    try {
        const respuesta = await axios.post<{ data: CitaCreada }>(`/api/publico/${slug}/reservas`, {
            servicios_ids: serviciosIds,
            profesional_id: profesionalId ?? undefined,
            inicio,
            nombre: datosDelCliente.nombre,
            celular: datosDelCliente.celular,
            correo: datosDelCliente.correo || undefined,
            nota: datosDelCliente.nota || undefined,
            autorizacion_datos: datosDelCliente.autorizacionDatos,
        });

        return respuesta.data.data;
    } catch (error) {
        if (error instanceof AxiosError && error.response?.status === 409) {
            const datos = error.response.data as ErrorReserva;

            throw new ErrorDeReservaPublica(datos.mensaje, datos.horasCercanas);
        }

        if (error instanceof AxiosError && error.response?.status === 429) {
            throw new ErrorDeLimiteDeIntentos(segundosRestantesDe429(error));
        }

        throw error;
    }
}
