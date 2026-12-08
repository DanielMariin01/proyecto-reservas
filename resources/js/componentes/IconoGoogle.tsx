import type { ReactElement } from 'react';

interface PropiedadesIconoGoogle {
    size?: number;
    className?: string;
}

/**
 * Misma excepción de marca que IconoWhatsapp/IconoFacebook/IconoInstagram
 * (skill diseno-reservas, sección 2): Lucide no tiene el logo de Google,
 * y este botón es un canal de inicio de sesión reconocible, no un ícono
 * genérico de interfaz. Glifo oficial de 4 colores, inline.
 */
export default function IconoGoogle({ size = 20, className }: PropiedadesIconoGoogle): ReactElement {
    return (
        <svg viewBox="0 0 18 18" width={size} height={size} className={className} aria-hidden="true">
            <path
                fill="#4285F4"
                d="M17.64 9.2045c0-.6381-.0573-1.2518-.1636-1.8409H9v3.4814h4.8436c-.2086 1.125-.8427 2.0782-1.7959 2.7164v2.2582h2.9087c1.7018-1.5668 2.6836-3.874 2.6836-6.6151z"
            />
            <path
                fill="#34A853"
                d="M9 18c2.43 0 4.4673-.8059 5.9564-2.1805l-2.9087-2.2582c-.8064.5409-1.8382.8605-3.0477.8605-2.3436 0-4.3282-1.5832-5.0359-3.7104H.9573v2.3318C2.4382 15.9832 5.4818 18 9 18z"
            />
            <path
                fill="#FBBC05"
                d="M3.9641 10.7114c-.1818-.5409-.2864-1.1182-.2864-1.7114s.1046-1.1705.2864-1.7114V4.9568H.9573C.3477 6.1731 0 7.5477 0 9s.3477 2.8268.9573 4.0432l3.0068-2.3318z"
            />
            <path
                fill="#EA4335"
                d="M9 3.5795c1.3214 0 2.5077.4541 3.4405 1.3459l2.5813-2.5814C13.4632.8918 11.4259 0 9 0 5.4818 0 2.4382 2.0168.9573 4.9568l3.0068 2.3318C4.6718 5.1623 6.6564 3.5795 9 3.5795z"
            />
        </svg>
    );
}
