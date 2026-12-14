import { useCallback } from 'react';
import type { Language } from '@/hooks/use-language';
import { useLanguage } from '@/hooks/use-language';
import type { Injury } from './types';

// Spanish for every English phrase of the Analysis Center. Components are
// written in English and pass each phrase through t(); a phrase missing here
// shows in English. Team names, player names and other data stay as ESPN
// sends them.
const SPANISH: Record<string, string> = {
    'Analysis Center': 'Centro de análisis',
    'Read the games of one day before you decide. Nothing is bet from here.':
        'Lee los partidos de un día antes de decidir. Desde aquí no se apuesta nada.',
    'Previous day': 'Día anterior',
    'Next day': 'Día siguiente',
    Day: 'Día',
    Today: 'Hoy',
    Tomorrow: 'Mañana',
    Language: 'Idioma',
    Football: 'Fútbol americano',
    Basketball: 'Baloncesto',
    Hockey: 'Hockey',
    Soccer: 'Fútbol',
    Sports: 'Deportes',
    League: 'Liga',
    'Search team': 'Buscar equipo',
    'Sort: kickoff time': 'Orden: hora de inicio',
    'Largest Elo rank gap': 'Mayor diferencia de rango Elo',
    'Longest streak': 'Racha más larga',
    'Most days of rest': 'Más días de descanso',
    'All games': 'Todos los partidos',
    'My favorites': 'Mis favoritos',
    'With a high-importance injury': 'Con una baja de importancia alta',
    'With a missing regular': 'Con un titular habitual fuera',
    'Uneven stakes': 'Lo que se juega es desigual',
    'Failed to load the games.': 'No se pudieron cargar los partidos.',
    'Failed to load the game.': 'No se pudo cargar el partido.',
    'Failed to save the favorite.': 'No se pudo guardar el favorito.',
    'Loading the games.': 'Cargando los partidos.',
    'Loading the game.': 'Cargando el partido.',
    'No games on this day.': 'No hay partidos este día.',
    'No games match the filters.': 'Ningún partido cumple los filtros.',
    Condition: 'Condición',
    Team: 'Equipo',
    'At stake': 'En juego',
    'Elo rank': 'Rango Elo',
    Record: 'Récord',
    'Home / road': 'Casa / fuera',
    Streak: 'Racha',
    'Last 5': 'Últimos 5',
    PF: 'PF',
    PA: 'PC',
    GF: 'GF',
    GA: 'GC',
    'Diff.': 'Dif.',
    Injuries: 'Bajas',
    Absences: 'Ausencias',
    Rest: 'Descanso',
    Home: 'Local',
    Away: 'Visitante',
    home: 'casa',
    road: 'fuera',
    d: 'd',
    Live: 'En juego',
    Final: 'Final',
    Analyze: 'Analizar',
    '★ Favorite': '★ Favorito',
    '☆ Favorite': '☆ Favorito',
    Dashboard: 'Panel',
    Favorites: 'Favoritos',
    'My favorite': 'Mi favorito',
    'Add my favorite': 'Marcar como mi favorito',
    'Remove my favorite': 'Quitar mi favorito',
    'No bet chosen': 'Sin apuesta elegida',
    'full game': 'partido completo',
    Change: 'Cambiar',
    'See details': 'Ver detalles',
    'Game details': 'Detalles del partido',
    'Full analysis': 'Análisis completo',
    'when chosen': 'al elegirla',
    'Points for': 'Puntos a favor',
    'Points against': 'Puntos en contra',
    'Goals for': 'Goles a favor',
    'Goals against': 'Goles en contra',
    Difference: 'Diferencia',
    'The games any user starred, in every league. Everyone sees this list; each user adds and removes only their own star.':
        'Los partidos que cualquier usuario marcó como favoritos, de todas las ligas. Todos ven esta lista; cada usuario pone y quita solo su propia estrella.',
    'Days with favorites:': 'Días con favoritos:',
    'Nobody has favorites on this day. Star a game (☆) on the page of its sport and everyone sees it here.':
        'Nadie tiene favoritos este día. Marca un partido (☆) en la página de su deporte y todos lo verán aquí.',
    'Favorites that ESPN does not show on this day right now:':
        'Favoritos que ESPN no muestra en este día ahora mismo:',
    // The Kalshi window. Group titles missing here stay as Kalshi writes them.
    'Kalshi bets': 'Apuestas de Kalshi',
    'Choose the bet you are going to make. It is saved with your favorite; you place it yourself on Kalshi.':
        'Elige la apuesta que vas a realizar. Se guarda con tu favorito; la apuesta la haces tú en Kalshi.',
    'All bets': 'Todas las apuestas',
    'Search bet or player': 'Buscar apuesta o jugador',
    'Update prices': 'Actualizar precios',
    'Loading the Kalshi bets.': 'Cargando las apuestas de Kalshi.',
    'Try again': 'Intentar de nuevo',
    'Kalshi has no open bets for this game now.':
        'Kalshi no tiene apuestas abiertas para este partido ahora.',
    'Kalshi has no bets for this league.':
        'Kalshi no tiene apuestas para esta liga.',
    'Kalshi did not answer. Try again in a moment.':
        'Kalshi no respondió. Inténtalo de nuevo en un momento.',
    'Some bets could not be read. Update the prices to see all of them.':
        'Algunas apuestas no se pudieron leer. Actualiza los precios para verlas todas.',
    'No bets match the filters.': 'Ninguna apuesta cumple los filtros.',
    'This bet is not open any more. Update the prices.':
        'Esta apuesta ya no está abierta. Actualiza los precios.',
    'Failed to save the bet.': 'No se pudo guardar la apuesta.',
    'Your bet:': 'Tu apuesta:',
    'You have not chosen a bet yet.': 'Todavía no has elegido una apuesta.',
    'Choose bet': 'Elegir apuesta',
    'Change bet': 'Cambiar apuesta',
    'Remove bet': 'Quitar apuesta',
    'Open in Kalshi': 'Abrir en Kalshi',
    'Show all': 'Ver todas',
    Winner: 'Ganador',
    Spread: 'Hándicap',
    'Total Points': 'Total de puntos',
    'Total Goals': 'Total de goles',
    'Team Total': 'Total por equipo',
    BTTS: 'Ambos equipos marcan',
    'Both Teams to Score': 'Ambos equipos anotan',
    Overtime: 'Prórroga',
    'Winning Margin': 'Margen de victoria',
    '1st Half Winner': 'Ganador de la 1.ª mitad',
    '2nd Half Winner': 'Ganador de la 2.ª mitad',
    '1st Half Spread': 'Hándicap de la 1.ª mitad',
    '2nd Half Spread': 'Hándicap de la 2.ª mitad',
    '1st Half Total': 'Total de la 1.ª mitad',
    '2nd Half Total': 'Total de la 2.ª mitad',
    '1st Half Team Total': 'Total por equipo de la 1.ª mitad',
    'Uneven stakes:': 'Se juegan cosas distintas:',
    'needs it more': 'lo necesita más',
    Indoor: 'Bajo techo',
    'Elo rank: the team’s place in our Elo model (1 is the best). PF and PA: average points for and against per game this season; the # under them is the team’s place in the league in attack and in defense (1 is the best). Rest: days since the last game. Last 5: the newest game is on the left.':
        'Rango Elo: el puesto del equipo en nuestro modelo Elo (1 es el mejor). PF y PC: puntos a favor y en contra por partido esta temporada; el # debajo es el puesto del equipo en la liga en ataque y en defensa (1 es el mejor). Descanso: días desde el último partido. Últimos 5: el partido más reciente está a la izquierda.',
    'Elo rank: the team’s place in our Elo model for this league (1 is the best). GF and GA: average goals for and against per game this season; the # under them is the team’s place in the league in attack and in defense (1 is the best). Absences: regular starters missing from the published lineup. Last 5: the newest game is on the left.':
        'Rango Elo: el puesto del equipo en nuestro modelo Elo de esta liga (1 es el mejor). GF y GC: goles a favor y en contra por partido esta temporada; el # debajo es el puesto del equipo en la liga en ataque y en defensa (1 es el mejor). Ausencias: titulares habituales que faltan en la alineación publicada. Últimos 5: el partido más reciente está a la izquierda.',
    'Game analysis': 'Análisis del partido',
    Close: 'Cerrar',
    'High stakes': 'Mucho en juego',
    'Medium stakes': 'Algo en juego',
    'Low stakes': 'Poco en juego',
    'Nothing at stake': 'Nada en juego',
    'Postseason game': 'Partido de postemporada',
    Eliminated: 'Eliminado',
    'Out of the race': 'Fuera de la carrera',
    'Already in the postseason': 'Ya clasificado a la postemporada',
    'Playing for the conference title': 'Juega por el título de conferencia',
    'Already bowl eligible': 'Ya elegible para un bowl',
    'In the race': 'En la carrera',
    'Early in the season': 'Inicio de temporada',
    'Long shot': 'Opción remota',
    'Almost sure to qualify': 'Casi seguro de clasificar',
    'Non-conference game': 'Partido fuera de la conferencia',
    'Out of the top-4 conference seeds':
        'Fuera de los 4 primeros de la conferencia',
    'Top-4 conference seed secured': 'Puesto entre los 4 primeros asegurado',
    'Independent team': 'Equipo independiente',
    'In the title race': 'En la lucha por el título',
    'In the race for a qualification place':
        'En la lucha por un puesto de clasificación',
    'Fighting to avoid relegation': 'Luchando por evitar el descenso',
    'Nothing left to play for': 'Ya no se juega nada',
    'Chance of bowl eligibility': 'Probabilidad de ser elegible para un bowl',
    'Chance of a top-4 conference seed':
        'Probabilidad de quedar entre los 4 primeros de la conferencia',
    'Chance of the top 10 (play-in)':
        'Probabilidad de quedar entre los 10 primeros (play-in)',
    'Playoff chance': 'Probabilidad de playoffs',
    'Chance to win the league': 'Probabilidad de ganar la liga',
    'Chance to finish in:': 'Probabilidad de terminar en:',
    'Chance to stay out of:': 'Probabilidad de evitar:',
    'If it loses': 'Si pierde',
    Now: 'Ahora',
    'If it wins': 'Si gana',
    'This game moves the chance by': 'Este partido mueve la probabilidad en',
    'No depth chart': 'Sin depth chart',
    'High importance': 'Importancia alta',
    'Medium importance': 'Importancia media',
    'Low importance': 'Importancia baja',
    Out: 'Fuera',
    'Injured reserve': 'Reserva de lesionados',
    Doubtful: 'Dudoso',
    Questionable: 'En duda',
    'Not in the starting lineup': 'No está en la alineación titular',
    Starter: 'Titular',
    Backup: 'Suplente',
    'Low on the depth chart': 'Bajo en el depth chart',
    'Not on the depth chart': 'No está en el depth chart',
    '1st quarter': '1.er cuarto',
    '2nd quarter': '2.º cuarto',
    '3rd quarter': '3.er cuarto',
    '4th quarter': '4.º cuarto',
    '1st period': '1.er periodo',
    '2nd period': '2.º periodo',
    '3rd period': '3.er periodo',
    'First half': 'Primera mitad',
    'Second half': 'Segunda mitad',
    'Full game': 'Partido completo',
    scores: 'anota',
    allows: 'recibe',
    'No injuries listed.': 'No hay lesiones en la lista.',
    'No regular is missing from the lineup.':
        'No falta ningún titular habitual en la alineación.',
    'Last game played:': 'Último partido jugado:',
    'Games missed:': 'Partidos perdidos:',
    'Team record without him:': 'Récord del equipo sin él:',
    'He played the last game.': 'Jugó el último partido.',
    'No box-score line this season, so we cannot tell when the absence started.':
        'Sin línea en el box score esta temporada: no se sabe cuándo empezó la baja.',
    'Reported:': 'Reportado:',
    'Expected back:': 'Regreso estimado:',
    'Starts in the last 5:': 'Titularidades en los últimos 5:',
    'What is at stake': 'Qué se juega',
    'games left:': 'partidos restantes:',
    'No standings for this team.': 'No hay clasificación para este equipo.',
    'needs this game more than its opponent.':
        'necesita este partido más que su rival.',
    'Days since the last game': 'Días desde el último partido',
    'last game': 'último partido',
    'Same rest for both teams.': 'Mismo descanso para los dos equipos.',
    'has more rest, in days:': 'tiene más descanso, en días:',
    Weather: 'Clima',
    'No forecast yet.': 'Aún no hay pronóstico.',
    'Played indoors: the weather does not affect this game.':
        'Se juega bajo techo: el clima no afecta este partido.',
    Temperature: 'Temperatura',
    'Wind gusts': 'Ráfagas de viento',
    'Chance of rain': 'Probabilidad de lluvia',
    'High impact: strong wind, likely rain, or deep cold can cut the scoring and the passing game.':
        'Impacto alto: viento fuerte, lluvia probable o frío intenso pueden bajar la anotación y el juego de pase.',
    'Medium impact: watch the wind and the rain.':
        'Impacto medio: atención al viento y a la lluvia.',
    'Low impact: good conditions to score.':
        'Impacto bajo: buenas condiciones para anotar.',
    'Earlier meetings': 'Enfrentamientos anteriores',
    'Last 5 games': 'Últimos 5 partidos',
    'Export data': 'Exportar datos',
    'Download everything the Analysis Center has for one day in a single JSON file: every game of the leagues you pick, with its full detail, the current Kalshi prices and a glossary of every field. Hand it to an AI to look for the best offer.':
        'Descarga en un solo archivo JSON todo lo que el Centro de análisis tiene de un día: cada partido de las ligas que elijas, con su detalle completo, los precios actuales de Kalshi y un glosario de cada campo. Pásaselo a una IA para buscar la mejor oferta.',
    Leagues: 'Ligas',
    All: 'Todas',
    None: 'Ninguna',
    'Download JSON': 'Descargar JSON',
    'Looking for the leagues with games…': 'Buscando las ligas con partidos…',
    'No league has games on this day.': 'Ninguna liga tiene partidos este día.',
    'Failed to load the leagues.': 'No se pudieron cargar las ligas.',
    'Preparing the file…': 'Preparando el archivo…',
    'Leagues picked:': 'Ligas elegidas:',
    'The first export of a day reads the box scores of many earlier games from ESPN and can take a minute or two. Later exports are fast.':
        'La primera exportación de un día lee de ESPN los box scores de muchos partidos anteriores y puede tardar uno o dos minutos. Las siguientes son rápidas.',
    'The export failed. Try again, or pick fewer leagues.':
        'La exportación falló. Inténtalo de nuevo o elige menos ligas.',
    'Downloaded:': 'Descargado:',
    'games in': 'partidos en',
    leagues: 'ligas',
    'No games:': 'Sin partidos:',
    'Could not be read:': 'No se pudieron leer:',
    'Prompt for the AI': 'Instrucción para la IA',
    Copy: 'Copiar',
    Copied: 'Copiado',
    'I am attaching a JSON file with the games of the day, the data our Analysis Center has on each one, and the current Kalshi prices (market). The about section explains every field: read it first. Find the bet with the best value of the day: the one where the real chance is furthest above what the price asks for, not simply the most likely winner.':
        'Te adjunto un archivo JSON con los partidos del día, los datos que nuestro Centro de análisis tiene de cada uno y los precios actuales de Kalshi (market). La sección about explica cada campo: léela primero. Busca la apuesta con mejor valor del día: aquella cuya probabilidad real supera por más lo que exige el precio, no simplemente el ganador más probable.',
    '1. Use only games with state pre and market.status ok, and only the bets and prices in the file. Do not invent prices or data. Say which games you left out and why.':
        '1. Usa solo partidos con state pre y market.status ok, y solo las apuestas y los precios del archivo. No inventes precios ni datos. Di qué partidos dejaste fuera y por qué.',
    '2. For each bet you consider, start from the chance the market gives (implied_pct; for no, 100 minus it) and move it only for concrete reasons in the data: attack and defense, scoring by period, injuries, rest, home or away, recent form, what is at stake, weather. The market already knows the public facts, so a big difference needs strong evidence.':
        '2. Para cada apuesta que consideres, parte de la probabilidad que da el mercado (implied_pct; para no, 100 menos ese valor) y muévela solo por razones concretas de los datos: ataque y defensa, puntos por periodo, lesiones, descanso, local o visitante, forma reciente, lo que se juega, clima. El mercado ya conoce los datos públicos, así que una diferencia grande necesita evidencia fuerte.',
    '3. Check both sides, yes and no, of the winner, the spreads, the totals and the other groups. Edge = your chance − break_even_pct of that side (it already includes the estimated fee). Discard an edge under 3 points, and be wary of low volume, partial data and early-season averages.':
        '3. Revisa los dos lados, yes y no, del ganador, los hándicaps, los totales y los demás grupos. Ventaja = tu probabilidad − break_even_pct de ese lado (ya incluye la comisión estimada). Descarta una ventaja menor de 3 puntos y desconfía del volumen bajo, los datos parciales y los promedios de inicio de temporada.',
    '4. Give me a table with your top 3, at most one bet per game, ordered by edge and by how solid the evidence is: game, bet and side, price, odds, market chance, your chance (with a range), break-even, edge and confidence (high, medium, low).':
        '4. Dame una tabla con tu top 3, como máximo una apuesta por partido, ordenada por la ventaja y por lo sólida que es la evidencia: partido, apuesta y lado, precio, cuota, probabilidad del mercado, tu probabilidad (con un rango), punto de equilibrio, ventaja y confianza (alta, media, baja).',
    '5. For each pick, cite the exact data behind it, the strongest argument against it, and the highest price at which it still has value. Then say which one is the best offer and which of the three is the safest.':
        '5. Para cada elección cita los datos exactos que la respaldan, el argumento más fuerte en contra y el precio máximo al que todavía tiene valor. Después di cuál es la mejor oferta y cuál de las tres es la más segura.',
    'If fewer than three bets have real value, give fewer. If none does, say clearly that there is no good offer today instead of forcing a pick.':
        'Si menos de tres apuestas tienen valor real, da menos. Si ninguna lo tiene, di claramente que hoy no hay una buena oferta en lugar de forzar una elección.',
    'Attach the downloaded file to your conversation with the AI and paste this prompt. The prices move: download the file again just before you ask, and check the price on Kalshi. The answer is the AI’s reading of the data, not a prediction from this app.':
        'Adjunta el archivo descargado a tu conversación con la IA y pega esta instrucción. Los precios se mueven: descarga el archivo de nuevo justo antes de preguntar y comprueba el precio en Kalshi. La respuesta es la lectura que la IA hace de los datos, no una predicción de esta app.',
    Attack: 'Ataque',
    Defense: 'Defensa',
    of: 'de',
    'Against any opponent, this season and the one before.':
        'Contra cualquier rival, esta temporada y la anterior.',
    'No games in the seasons we read.':
        'No hay partidos en las temporadas leídas.',
    vs: 'vs',
    'Ties:': 'Empates:',
    'Draws:': 'Empates:',
    'Seasons read:': 'Temporadas leídas:',
    'No meetings in the seasons we read.':
        'No hay enfrentamientos en las temporadas leídas.',
    at: 'en',
    Tie: 'Empate',
    Draw: 'Empate',
    Won: 'Ganó',
    'Main injuries': 'Bajas principales',
    'Missing regulars': 'Titulares habituales fuera',
    'ESPN publishes no soccer injury report. A regular starter (3 or more starts in the last 5 games) who is not in the published starting lineup shows here.':
        'ESPN no publica lesiones de fútbol. Aquí aparece un titular habitual (3 o más titularidades en los últimos 5 partidos) que no está en la alineación titular publicada.',
    'The lineup is not published yet. These are the regular starters:':
        'La alineación aún no está publicada. Estos son los titulares habituales:',
    'No regular starters found in the box scores.':
        'No se encontraron titulares habituales en los box scores.',
    'Average points per period': 'Puntos promedio por periodo',
    'Average goals per half': 'Goles promedio por mitad',
    Season: 'Temporada',
    'Today’s condition': 'Condición de hoy',
    'Green: the better team in that period.':
        'Verde: el mejor equipo en ese periodo.',
    'Games counted:': 'Partidos contados:',
    'Admin role required.': 'Se necesita el rol de administrador.',
    Administration: 'Administración',
    Users: 'Usuarios',
    'Create users, change their role and reset their password.':
        'Crea usuarios, cambia su rol y restablece su contraseña.',
    'Search by name or email': 'Buscar por nombre o correo',
    Name: 'Nombre',
    Email: 'Correo',
    Role: 'Rol',
    'Email verified': 'Correo verificado',
    'Two-factor': 'Dos pasos',
    Created: 'Creado',
    Actions: 'Acciones',
    you: 'tú',
    Admin: 'Admin',
    User: 'Usuario',
    Yes: 'Sí',
    No: 'No',
    On: 'Activo',
    Off: 'Inactivo',
    'No user matches the search.': 'Ningún usuario coincide con la búsqueda.',
    Edit: 'Editar',
    'New user': 'Nuevo usuario',
    'Edit user': 'Editar usuario',
    'Change the name, the email or the role.':
        'Cambia el nombre, el correo o el rol.',
    'The user signs in with this email and password.':
        'El usuario entra con este correo y esta contraseña.',
    Administrator: 'Administrador',
    Cancel: 'Cancelar',
    Save: 'Guardar',
    Create: 'Crear',
    Password: 'Contraseña',
    'Confirm password': 'Confirmar contraseña',
    'Reset password': 'Restablecer contraseña',
    'This is your own password.': 'Es tu propia contraseña.',
    'The user is signed out of every device and must use the new password.':
        'Se cierra la sesión del usuario en todos sus dispositivos y deberá usar la nueva contraseña.',
    Delete: 'Eliminar',
    'Delete user': 'Eliminar usuario',
    'The account, its favorites and its passkeys are deleted. This cannot be undone.':
        'Se eliminan la cuenta, sus favoritos y sus passkeys. No se puede deshacer.',
    'User created.': 'Usuario creado.',
    'User updated.': 'Usuario actualizado.',
    'Password reset.': 'Contraseña restablecida.',
    'User deleted.': 'Usuario eliminado.',
    'You cannot delete your own account here.':
        'No puedes eliminar tu propia cuenta desde aquí.',
    'You cannot remove your own admin role.':
        'No puedes quitarte tu propio rol de administrador.',
    'Profile updated.': 'Perfil actualizado.',
    'Password updated.': 'Contraseña actualizada.',
};

export function translate(language: Language, text: string): string {
    return language === 'es' ? (SPANISH[text] ?? text) : text;
}

/** The language and a t() bound to it. */
export function useT(): {
    language: Language;
    t: (text: string) => string;
} {
    const { language } = useLanguage();
    const t = useCallback(
        (text: string) => translate(language, text),
        [language],
    );

    return { language, t };
}

/** A result letter: W/L/T (D in soccer) in English, G/P/E in Spanish. */
export function letter(result: string, language: Language): string {
    if (language !== 'es') {
        return result;
    }

    return result === 'W' ? 'G' : result === 'L' ? 'P' : 'E';
}

// Spanish names for the positions ESPN reports. English uses ESPN's own name.
const POSITION_ES: Record<string, string> = {
    QB: 'Quarterback',
    RB: 'Corredor',
    FB: 'Fullback',
    WR: 'Receptor abierto',
    TE: 'Ala cerrada',
    OT: 'Tackle ofensivo',
    T: 'Tackle ofensivo',
    OG: 'Guardia ofensivo',
    G_football: 'Guardia ofensivo',
    C_football: 'Centro',
    OL: 'Línea ofensiva',
    DE: 'Ala defensiva',
    DT: 'Tackle defensivo',
    NT: 'Tackle nariz',
    DL: 'Línea defensiva',
    LB: 'Apoyador',
    ILB: 'Apoyador interior',
    OLB: 'Apoyador exterior',
    CB: 'Esquinero',
    S: 'Profundo',
    FS: 'Profundo libre',
    SS: 'Profundo fuerte',
    DB: 'Defensivo profundo',
    K: 'Pateador',
    PK: 'Pateador',
    P: 'Despejador',
    LS: 'Snapper largo',
    PG: 'Base',
    SG: 'Escolta',
    SF: 'Alero',
    PF: 'Ala-pívot',
    C_basketball: 'Pívot',
    G_basketball: 'Base / escolta',
    F_basketball: 'Alero / ala-pívot',
    C_hockey: 'Centro',
    LW_hockey: 'Ala izquierda',
    RW_hockey: 'Ala derecha',
    W: 'Ala',
    D_hockey: 'Defensa',
    G_hockey: 'Portero',
    G_soccer: 'Portero',
    GK_soccer: 'Portero',
    D_soccer: 'Defensa',
    CD_soccer: 'Defensa central',
    LB_soccer: 'Lateral izquierdo',
    RB_soccer: 'Lateral derecho',
    WB_soccer: 'Carrilero',
    DM_soccer: 'Mediocentro defensivo',
    M_soccer: 'Centrocampista',
    CM_soccer: 'Centrocampista',
    LM_soccer: 'Interior izquierdo',
    RM_soccer: 'Interior derecho',
    AM_soccer: 'Mediapunta',
    F_soccer: 'Delantero',
    CF_soccer: 'Delantero centro',
    LW_soccer: 'Extremo izquierdo',
    RW_soccer: 'Extremo derecho',
    SUB_soccer: 'Suplente',
};

export function positionLabel(
    injury: Pick<Injury, 'position' | 'position_name'>,
    language: Language,
    category: string,
): string {
    const abbr = (injury.position || '').toUpperCase();

    if (language === 'es') {
        // Soccer adds a side: "CD-L" is a center-left defender.
        const base = category === 'soccer' ? abbr.split('-')[0] : abbr;
        const name =
            POSITION_ES[`${base}_${category}`] ??
            (category === 'soccer' ? undefined : POSITION_ES[base]);

        if (name) {
            return name;
        }
    }

    return injury.position_name || abbr || '—';
}

function locale(language: Language): string {
    return language === 'es' ? 'es-ES' : 'en-US';
}

export function shortDate(value: string | null, language: Language): string {
    if (!value) {
        return '—';
    }

    const when = new Date(`${value}T12:00:00Z`);

    if (Number.isNaN(when.getTime())) {
        return value;
    }

    return when.toLocaleDateString(locale(language), {
        day: 'numeric',
        month: 'short',
        timeZone: 'UTC',
    });
}

export function kickoffText(
    game: { state: string; start_time: string | null },
    language: Language,
): string {
    if (game.state === 'in') {
        return translate(language, 'Live');
    }

    if (game.state === 'post') {
        return translate(language, 'Final');
    }

    if (!game.start_time) {
        return '—';
    }

    const when = new Date(game.start_time);

    if (Number.isNaN(when.getTime())) {
        return '—';
    }

    return when.toLocaleString(locale(language), {
        timeZone: 'America/New_York',
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        hour: 'numeric',
        minute: '2-digit',
    });
}

/** Only the time of kickoffText: for lists that already show one day. */
export function kickoffTime(
    game: { state: string; start_time: string | null },
    language: Language,
): string {
    const when = game.start_time ? new Date(game.start_time) : null;

    if (
        game.state === 'in' ||
        game.state === 'post' ||
        !when ||
        Number.isNaN(when.getTime())
    ) {
        return kickoffText(game, language);
    }

    return when.toLocaleTimeString(locale(language), {
        timeZone: 'America/New_York',
        hour: 'numeric',
        minute: '2-digit',
    });
}

export function num(value: number | null | undefined, digits = 1): string {
    return value == null ? '—' : value.toFixed(digits);
}

export function pct(value: number | null | undefined): string {
    return value == null ? '—' : `${Math.round(value * 100)}%`;
}

export function shiftDay(value: string, days: number): string {
    const when = new Date(`${value}T12:00:00Z`);
    when.setUTCDate(when.getUTCDate() + days);

    return when.toISOString().slice(0, 10);
}
