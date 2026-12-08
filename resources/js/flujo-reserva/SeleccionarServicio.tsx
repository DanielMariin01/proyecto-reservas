import { Check, Scissors, X } from 'lucide-react';
import type { ReactElement } from 'react';
import { useState } from 'react';
import Boton from '@/componentes/Boton';
import Tarjeta from '@/componentes/Tarjeta';
import type { Servicio } from '@/tipos';

interface PropiedadesSeleccionarServicio {
    servicios: Servicio[];
    cargando: boolean;
    /** Ya elegido al entrar (p. ej. "Agendar" en una tarjeta de servicio puntual): queda marcado para que el cliente pueda sumar más. */
    preseleccionados?: number[];
    onElegir: (serviciosElegidos: Servicio[]) => void;
    onCerrar: () => void;
}

export default function SeleccionarServicio({
    servicios,
    cargando,
    preseleccionados = [],
    onElegir,
    onCerrar,
}: PropiedadesSeleccionarServicio): ReactElement {
    const [idsSeleccionados, setIdsSeleccionados] = useState<number[]>(preseleccionados);

    function alternar(servicio: Servicio): void {
        setIdsSeleccionados((actuales) =>
            actuales.includes(servicio.id) ? actuales.filter((id) => id !== servicio.id) : [...actuales, servicio.id],
        );
    }

    const serviciosSeleccionados = servicios.filter((servicio) => idsSeleccionados.includes(servicio.id));
    const precioTotal = serviciosSeleccionados.reduce((total, servicio) => total + servicio.precio, 0);

    return (
        <div className="relative flex max-h-[90vh] w-full max-w-2xl flex-col overflow-hidden rounded-tarjeta bg-blanco">
            <button
                type="button"
                onClick={onCerrar}
                aria-label="Cerrar"
                className="absolute right-4 top-4 z-10 flex h-9 w-9 items-center justify-center rounded-full bg-tinta text-blanco"
            >
                <X size={18} />
            </button>

            <div className="scroll-primario min-h-0 flex-1 overflow-y-auto p-6">
                <h2 className="mb-1 text-xl font-semibold text-tinta">¿Qué quieres reservar?</h2>
                <p className="mb-4 text-sm text-texto-suave">Puedes elegir uno o varios servicios.</p>

                {cargando && (
                    <div className="grid gap-4 sm:grid-cols-2" aria-label="Cargando servicios">
                        {[1, 2, 3, 4].map((n) => (
                            <div key={n} className="h-24 animate-pulse rounded-tarjeta bg-gris-claro" />
                        ))}
                    </div>
                )}

                {!cargando && servicios.length === 0 && (
                    <p className="text-sm text-texto-suave">Este negocio aún no tiene servicios disponibles.</p>
                )}

                {!cargando && servicios.length > 0 && (
                    <div className="grid gap-4 sm:grid-cols-2">
                        {servicios.map((servicio) => {
                            const seleccionado = idsSeleccionados.includes(servicio.id);

                            return (
                                <button type="button" key={servicio.id} onClick={() => alternar(servicio)} className="text-left">
                                    <Tarjeta
                                        className={`flex h-full items-center gap-3 hover:shadow-none ${
                                            seleccionado ? 'border-2 border-primario' : 'border-2 border-transparent'
                                        }`}
                                    >
                                        {servicio.foto ? (
                                            <img src={servicio.foto} alt="" className="h-14 w-14 shrink-0 rounded-boton object-cover" />
                                        ) : (
                                            <span className="flex h-14 w-14 shrink-0 items-center justify-center rounded-boton bg-fondo-panel text-texto-suave">
                                                <Scissors size={24} strokeWidth={1.75} />
                                            </span>
                                        )}
                                        <span className="min-w-0 flex-1">
                                            <span className="block font-semibold text-tinta">{servicio.nombre}</span>
                                            <span className="block text-sm text-texto-suave">
                                                ${servicio.precio.toLocaleString('es-CO')} · {servicio.duracionMinutos} min
                                            </span>
                                        </span>
                                        <span
                                            className={`flex h-6 w-6 shrink-0 items-center justify-center rounded-full border-2 ${
                                                seleccionado ? 'border-primario bg-primario text-blanco' : 'border-gris-claro'
                                            }`}
                                        >
                                            {seleccionado && <Check size={14} strokeWidth={2.5} />}
                                        </span>
                                    </Tarjeta>
                                </button>
                            );
                        })}
                    </div>
                )}
            </div>

            <div className="flex items-center justify-between gap-4 border-t border-gris-claro p-6 pt-4">
                <p className="text-sm text-texto-suave">
                    {serviciosSeleccionados.length === 0
                        ? 'Elige al menos un servicio'
                        : `${serviciosSeleccionados.length} servicio${serviciosSeleccionados.length > 1 ? 's' : ''} · $${precioTotal.toLocaleString('es-CO')}`}
                </p>
                <Boton onClick={() => onElegir(serviciosSeleccionados)} disabled={serviciosSeleccionados.length === 0}>
                    Continuar
                </Boton>
            </div>
        </div>
    );
}
