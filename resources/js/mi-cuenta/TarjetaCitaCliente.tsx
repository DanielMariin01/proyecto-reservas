import { Banknote, Building2, Calendar, Clock, Repeat, Scissors, UserCog, XCircle } from 'lucide-react';
import type { ReactElement } from 'react';
import AvatarIniciales from '@/componentes/AvatarIniciales';
import Boton from '@/componentes/Boton';
import Insignia from '@/componentes/Insignia';
import LineaDetalle from '@/componentes/LineaDetalle';
import Tarjeta from '@/componentes/Tarjeta';
import type { CitaDeCuenta } from '@/tipos';

const ESTADOS_CON_INSIGNIA = ['confirmada', 'pendiente', 'cancelada', 'no_asistio', 'completada', 'en_atencion'] as const;

const ETIQUETAS_ESTADO: Record<(typeof ESTADOS_CON_INSIGNIA)[number], string> = {
    confirmada: 'Confirmada',
    pendiente: 'Pendiente',
    completada: 'Completada',
    en_atencion: 'En atención',
    cancelada: 'Cancelada',
    no_asistio: 'No asistió',
};

function esEstadoConInsignia(estado: string): estado is (typeof ESTADOS_CON_INSIGNIA)[number] {
    return (ESTADOS_CON_INSIGNIA as readonly string[]).includes(estado);
}

interface PropiedadesTarjetaCitaCliente {
    cita: CitaDeCuenta;
    onCancelar: () => void;
    onCambiarHora: () => void;
    onCambiarProfesional: () => void;
    onCambiarServicio: () => void;
    onDejarResena: () => void;
}

export default function TarjetaCitaCliente({
    cita,
    onCancelar,
    onCambiarHora,
    onCambiarProfesional,
    onCambiarServicio,
    onDejarResena,
}: PropiedadesTarjetaCitaCliente): ReactElement {
    return (
        <Tarjeta className="border-2 border-primario">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="min-w-0 truncate text-base font-semibold text-tinta">{cita.nombreNegocio}</h2>
                {esEstadoConInsignia(cita.estado) && <Insignia estado={cita.estado} texto={ETIQUETAS_ESTADO[cita.estado]} />}
            </div>

            <div className="mt-3 space-y-2">
                <LineaDetalle icono={Scissors} texto={cita.servicio} />
                <div className="flex items-center gap-2">
                    {cita.profesionalFoto ? (
                        <img src={cita.profesionalFoto} alt="" className="h-8 w-8 shrink-0 rounded-full object-cover" />
                    ) : (
                        <AvatarIniciales nombre={cita.profesional} tamano={32} />
                    )}
                    <span className="text-sm text-tinta">{cita.profesional}</span>
                </div>
                <LineaDetalle icono={Calendar} texto={`${cita.fechaVisible}, ${cita.horaVisible}`} />
                {cita.direccion && <LineaDetalle icono={Building2} texto={cita.direccion} />}
                <LineaDetalle icono={Banknote} texto={`$${cita.precio.toLocaleString('es-CO')}`} />
            </div>

            {(cita.puedeReprogramar || cita.puedeCancelar) && (
                <div className="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
                    {cita.puedeReprogramar && (
                        <BotonAccion icono={Clock} texto="Cambiar hora" onClick={onCambiarHora} />
                    )}
                    {cita.puedeReprogramar && (
                        <BotonAccion icono={UserCog} texto="Cambiar profesional" onClick={onCambiarProfesional} />
                    )}
                    {cita.puedeReprogramar && (
                        <BotonAccion icono={Repeat} texto="Cambiar servicio" onClick={onCambiarServicio} />
                    )}
                    {cita.puedeCancelar && <BotonAccion icono={XCircle} texto="Cancelar" onClick={onCancelar} />}
                </div>
            )}

            {cita.puedeDejarResena && (
                <Boton onClick={onDejarResena} className="mt-3 w-full sm:w-auto">
                    Dejar mi reseña
                </Boton>
            )}

            {cita.resena && (
                <div className="mt-4 border-t border-gris-claro pt-3">
                    <p className="text-sm font-semibold text-tinta">Tu reseña: {cita.resena.calificacion} ★</p>
                    <p className="mt-1 text-sm text-texto-suave">&ldquo;{cita.resena.comentario}&rdquo;</p>
                    {cita.resena.respuestaTexto && (
                        <div className="mt-2 rounded-boton bg-fondo-panel p-3">
                            <p className="text-xs font-semibold text-tinta">Respuesta de {cita.nombreNegocio}</p>
                            <p className="mt-1 text-sm text-texto-suave">{cita.resena.respuestaTexto}</p>
                        </div>
                    )}
                </div>
            )}
        </Tarjeta>
    );
}

interface PropiedadesBotonAccion {
    icono: typeof Clock;
    texto: string;
    onClick: () => void;
}

function BotonAccion({ icono: Icono, texto, onClick }: PropiedadesBotonAccion): ReactElement {
    return (
        <button
            type="button"
            onClick={onClick}
            className="flex h-11 items-center justify-center gap-2 rounded-boton border border-gris-claro px-2 text-sm font-medium text-tinta transition-colors hover:border-primario hover:text-primario"
        >
            <Icono size={16} strokeWidth={1.75} className="shrink-0" />
            <span className="truncate">{texto}</span>
        </button>
    );
}
