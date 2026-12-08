import { useMemo, useState } from 'react';
import type { ReactElement } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import Boton from '@/componentes/Boton';
import { obtenerProfesionales, obtenerServicios } from '@/flujo-reserva/api/clientePublico';
import SeleccionarProfesional from '@/flujo-reserva/SeleccionarProfesional';
import SeleccionarServicio from '@/flujo-reserva/SeleccionarServicio';
import FormularioCancelar from '@/gestionar-cita/FormularioCancelar';
import FormularioReprogramar from '@/gestionar-cita/FormularioReprogramar';
import FormularioResena from '@/gestionar-cita/FormularioResena';
import type { CitaDeCuenta } from '@/tipos';
import { cancelarCitaDeCuenta, dejarResenaDeCuenta, esErrorDeGestionCita, obtenerMisCitas, reprogramarCitaDeCuenta } from './api/clienteCuenta';
import TarjetaCitaCliente from './TarjetaCitaCliente';

type Pestana = 'proximas' | 'historial';
type Accion = 'cancelar' | 'cambiarHora' | 'cambiarProfesional' | 'cambiarServicio' | 'resena';
type SubPaso = 'elegir' | 'calendario';

const CLAVE_CITAS = ['mi-cuenta-citas'];

export default function SeccionCitas(): ReactElement {
    const [pestana, setPestana] = useState<Pestana>('proximas');
    const [citaSeleccionada, setCitaSeleccionada] = useState<CitaDeCuenta | null>(null);
    const [accion, setAccion] = useState<Accion | null>(null);
    const [subPaso, setSubPaso] = useState<SubPaso>('elegir');
    const [profesionalElegido, setProfesionalElegido] = useState<number | null>(null);
    const [serviciosElegidos, setServiciosElegidos] = useState<number[] | null>(null);
    const queryClient = useQueryClient();

    const citasQuery = useQuery({ queryKey: CLAVE_CITAS, queryFn: obtenerMisCitas });

    const proximas = useMemo(() => (citasQuery.data ?? []).filter((cita) => cita.esProxima), [citasQuery.data]);
    const historial = useMemo(() => (citasQuery.data ?? []).filter((cita) => !cita.esProxima), [citasQuery.data]);

    const slug = citaSeleccionada?.negocioSlug ?? '';

    const serviciosDeLaCitaQuery = useQuery({
        queryKey: ['mi-cuenta-servicios-de-la-cita', slug, citaSeleccionada?.serviciosIds],
        queryFn: () => obtenerServicios(slug),
        enabled: citaSeleccionada !== null && accion === 'cambiarProfesional' && subPaso === 'elegir',
    });
    const serviciosDeLaCita = (serviciosDeLaCitaQuery.data ?? []).filter((servicio) => citaSeleccionada?.serviciosIds.includes(servicio.id));

    const profesionalesQuery = useQuery({
        queryKey: ['mi-cuenta-profesionales-para-cambiar', slug, citaSeleccionada?.serviciosIds],
        queryFn: () => obtenerProfesionales(slug, citaSeleccionada?.serviciosIds ?? []),
        enabled: citaSeleccionada !== null && accion === 'cambiarProfesional' && subPaso === 'elegir',
    });

    const catalogoServiciosQuery = useQuery({
        queryKey: ['mi-cuenta-catalogo-servicios', slug],
        queryFn: () => obtenerServicios(slug),
        enabled: citaSeleccionada !== null && accion === 'cambiarServicio' && subPaso === 'elegir',
    });

    function cerrarAccion(): void {
        setCitaSeleccionada(null);
        setAccion(null);
        setSubPaso('elegir');
        setProfesionalElegido(null);
        setServiciosElegidos(null);
    }

    function alExito(): void {
        queryClient.invalidateQueries({ queryKey: CLAVE_CITAS });
        cerrarAccion();
    }

    function elegirAccion(cita: CitaDeCuenta, accionElegida: Accion): void {
        setCitaSeleccionada(cita);
        setAccion(accionElegida);
        setSubPaso('elegir');
        setProfesionalElegido(null);
        setServiciosElegidos(null);
    }

    const mutacionCancelar = useMutation({
        mutationFn: (motivo: string) => cancelarCitaDeCuenta(citaSeleccionada!.id, motivo),
        onSuccess: alExito,
    });

    const mutacionReprogramar = useMutation({
        mutationFn: (inicio: string) =>
            reprogramarCitaDeCuenta(
                citaSeleccionada!.id,
                inicio,
                accion === 'cambiarProfesional' ? (profesionalElegido ?? undefined) : undefined,
                accion === 'cambiarServicio' ? (serviciosElegidos ?? undefined) : undefined,
            ),
        onSuccess: alExito,
    });

    const mutacionResena = useMutation({
        mutationFn: ({ calificacion, comentario }: { calificacion: number; comentario: string }) =>
            dejarResenaDeCuenta(citaSeleccionada!.id, calificacion, comentario),
        onSuccess: alExito,
    });

    if (citaSeleccionada && accion === 'cancelar') {
        return (
            <main className="flex min-h-screen items-center justify-center p-4">
                <FormularioCancelar
                    enviando={mutacionCancelar.isPending}
                    error={mensajeDeError(mutacionCancelar.error)}
                    onConfirmar={(motivo) => mutacionCancelar.mutate(motivo)}
                    onVolver={cerrarAccion}
                />
            </main>
        );
    }

    if (citaSeleccionada && accion === 'cambiarHora') {
        return (
            <main className="flex min-h-screen items-center justify-center p-4">
                <FormularioReprogramar
                    slug={citaSeleccionada.negocioSlug}
                    cita={citaSeleccionada}
                    enviando={mutacionReprogramar.isPending}
                    error={mensajeDeError(mutacionReprogramar.error)}
                    onConfirmar={(inicio) => mutacionReprogramar.mutate(inicio)}
                    onVolver={cerrarAccion}
                />
            </main>
        );
    }

    if (citaSeleccionada && accion === 'cambiarProfesional' && subPaso === 'elegir') {
        return (
            <div className="fixed inset-0 z-50 flex items-center justify-center bg-tinta/60 p-4">
                <SeleccionarProfesional
                    servicios={serviciosDeLaCita}
                    profesionales={profesionalesQuery.data ?? []}
                    cargando={profesionalesQuery.isLoading || serviciosDeLaCitaQuery.isLoading}
                    permitirCualquiera={false}
                    excluirProfesionalId={citaSeleccionada.profesionalId}
                    onElegir={(id) => {
                        setProfesionalElegido(id);
                        setSubPaso('calendario');
                    }}
                    onCerrar={cerrarAccion}
                />
            </div>
        );
    }

    if (citaSeleccionada && accion === 'cambiarProfesional' && subPaso === 'calendario') {
        const nombreElegido = profesionalesQuery.data?.find((profesional) => profesional.id === profesionalElegido)?.nombre ?? 'el profesional elegido';

        return (
            <main className="flex min-h-screen items-center justify-center p-4">
                <FormularioReprogramar
                    slug={citaSeleccionada.negocioSlug}
                    cita={citaSeleccionada}
                    profesionalIdOverride={profesionalElegido}
                    titulo={`Elige la fecha y hora con ${nombreElegido}`}
                    enviando={mutacionReprogramar.isPending}
                    error={mensajeDeError(mutacionReprogramar.error)}
                    onConfirmar={(inicio) => mutacionReprogramar.mutate(inicio)}
                    onVolver={() => setSubPaso('elegir')}
                />
            </main>
        );
    }

    if (citaSeleccionada && accion === 'cambiarServicio' && subPaso === 'elegir') {
        return (
            <div className="fixed inset-0 z-50 flex items-center justify-center bg-tinta/60 p-4">
                <SeleccionarServicio
                    servicios={catalogoServiciosQuery.data ?? []}
                    cargando={catalogoServiciosQuery.isLoading}
                    onElegir={(serviciosElegidosNuevos) => {
                        setServiciosElegidos(serviciosElegidosNuevos.map((servicio) => servicio.id));
                        setSubPaso('calendario');
                    }}
                    onCerrar={cerrarAccion}
                />
            </div>
        );
    }

    if (citaSeleccionada && accion === 'cambiarServicio' && subPaso === 'calendario') {
        return (
            <main className="flex min-h-screen items-center justify-center p-4">
                <FormularioReprogramar
                    slug={citaSeleccionada.negocioSlug}
                    cita={citaSeleccionada}
                    serviciosIdsOverride={serviciosElegidos ?? undefined}
                    titulo="Elige la fecha y hora para el nuevo servicio"
                    enviando={mutacionReprogramar.isPending}
                    error={mensajeDeError(mutacionReprogramar.error)}
                    onConfirmar={(inicio) => mutacionReprogramar.mutate(inicio)}
                    onVolver={() => setSubPaso('elegir')}
                />
            </main>
        );
    }

    if (citaSeleccionada && accion === 'resena') {
        return (
            <main className="flex min-h-screen items-center justify-center p-4">
                <FormularioResena
                    enviando={mutacionResena.isPending}
                    error={mensajeDeError(mutacionResena.error)}
                    onConfirmar={(calificacion, comentario) => mutacionResena.mutate({ calificacion, comentario })}
                    onVolver={cerrarAccion}
                />
            </main>
        );
    }

    const listaActual = pestana === 'proximas' ? proximas : historial;

    return (
        <div>
            <div className="flex gap-2">
                <button
                    type="button"
                    onClick={() => setPestana('proximas')}
                    className={`h-11 flex-1 rounded-boton text-sm font-semibold ${pestana === 'proximas' ? 'bg-primario text-blanco' : 'bg-blanco text-tinta'}`}
                >
                    Próximas
                </button>
                <button
                    type="button"
                    onClick={() => setPestana('historial')}
                    className={`h-11 flex-1 rounded-boton text-sm font-semibold ${pestana === 'historial' ? 'bg-primario text-blanco' : 'bg-blanco text-tinta'}`}
                >
                    Historial
                </button>
            </div>

            <div className="mt-4 space-y-4">
                {citasQuery.isLoading && (
                    <>
                        <div className="h-28 animate-pulse rounded-tarjeta bg-gris-claro" />
                        <div className="h-28 animate-pulse rounded-tarjeta bg-gris-claro" />
                    </>
                )}

                {citasQuery.isError && (
                    <div className="rounded-tarjeta bg-blanco p-6 text-center shadow-tarjeta">
                        <p className="text-sm text-texto-suave">Algo falló cargando tus citas. Código REF-CTA2.</p>
                        <Boton variante="contorno" className="mt-4" onClick={() => citasQuery.refetch()}>
                            Reintentar
                        </Boton>
                    </div>
                )}

                {citasQuery.data && pestana === 'proximas' && proximas.length === 0 && (
                    <p className="text-sm text-texto-suave">Aún no tienes citas próximas.</p>
                )}

                {citasQuery.data && pestana === 'historial' && historial.length === 0 && (
                    <p className="text-sm text-texto-suave">Todavía no tienes historial con nosotros.</p>
                )}

                {listaActual.map((cita) => (
                    <TarjetaCitaCliente
                        key={cita.id}
                        cita={cita}
                        onCancelar={() => elegirAccion(cita, 'cancelar')}
                        onCambiarHora={() => elegirAccion(cita, 'cambiarHora')}
                        onCambiarProfesional={() => elegirAccion(cita, 'cambiarProfesional')}
                        onCambiarServicio={() => elegirAccion(cita, 'cambiarServicio')}
                        onDejarResena={() => elegirAccion(cita, 'resena')}
                    />
                ))}
            </div>
        </div>
    );
}

function mensajeDeError(error: unknown): string | null {
    if (!error) {
        return null;
    }

    return esErrorDeGestionCita(error) ? error.message : 'Algo falló. Inténtalo de nuevo.';
}
