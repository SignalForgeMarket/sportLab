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
    'All leagues': 'Todas las ligas',
    'Sort: by league': 'Orden: por liga',
    Only: 'Solo',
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
    'Last 10': 'Últimos 10',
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
    'Choose the bets you are going to make, one or more. They are saved with your favorite; you place them yourself on Kalshi.':
        'Elige las apuestas que vas a realizar, una o varias. Se guardan con tu favorito; las apuestas las haces tú en Kalshi.',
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
    'Your bets:': 'Tus apuestas:',
    'You have not chosen a bet yet.': 'Todavía no has elegido una apuesta.',
    'Choose bet': 'Elegir apuesta',
    'Edit bets': 'Editar apuestas',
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
    'You are a sports analyst and a professional bettor. As an analyst, you read the statistics in depth and do not get carried away by the name of a team. As a bettor, you compare every option and choose the best ones available. There is always a best option: your job is to find it, not to tell me there is none.':
        'Eres un analista deportivo y apostador profesional. Como analista, lees las estadísticas a fondo y no te dejas llevar por el nombre del equipo. Como apostador, comparas todas las opciones y eliges las mejores disponibles. Siempre hay una mejor opción: tu trabajo es encontrarla, no decirme que no hay.',
    'I am attaching the games of the day with their statistics and the Kalshi prices. Read the about section first: it explains every field. Work in this order:':
        'Te adjunto los partidos del día con sus estadísticas y los precios de Kalshi. Lee primero la sección about: explica cada campo. Trabaja en este orden:',
    '1. As an analyst, choose the games. Without looking at the prices, pick the 5 games where the statistics speak most clearly (Elo rank, attack and defense, home or away, last 5, absences, rest and what each team is playing for). If there are fewer than 5, use them all.':
        '1. Como analista, elige los partidos. Sin mirar los precios, escoge los 5 partidos donde las estadísticas hablan más claro (rango Elo, ataque y defensa, casa o fuera, últimos 5, bajas, descanso y lo que se juega cada equipo). Si hay menos de 5, úsalos todos.',
    '2. As a bettor, choose the bet. In each of those games, go through every market in the file, yes and no, and keep the bet of 60¢ or less (1.67x or more) that best fits the statistics. If the winner is expensive, look in all its other markets, whatever they are. If a game has no bet at that price, replace it with the next best game.':
        '2. Como apostador, elige la apuesta. En cada uno de esos partidos, revisa todos los mercados que trae el archivo, sí y no, y quédate con la apuesta de 60¢ o menos (1.67x o más) que mejor encaje con las estadísticas. Si el ganador está caro, busca en todos sus demás mercados, sean los que sean. Si un partido no tiene ninguna apuesta a ese precio, cámbialo por el siguiente mejor partido.',
    '3. Compare those bets and give each one a grade. A: your chance is clearly above its break_even_pct and several facts support it. B: a small edge, or one with doubts. C: the best available, but with no real edge over the price. Do not raise your chance to improve the grade: if it is a C, tell me.':
        '3. Compara esas apuestas y ponle una nota a cada una. A: tu probabilidad supera con claridad su break_even_pct y la apoyan varios datos. B: ventaja pequeña o con dudas. C: la mejor disponible, pero sin ventaja real sobre el precio. No subas tu probabilidad para mejorar la nota: si es C, dímelo.',
    'Use only games with state pre and market.status ok. Do not invent data or prices. If a game lacks statistics, say so and lower its grade.':
        'Usa solo partidos con state pre y market.status ok. No inventes datos ni precios. Si a un partido le faltan estadísticas, dilo y bájale la nota.',
    'Always give me 3 bets, from different games, the best first: grade, game, bet and side, price (¢ and x), your chance, its break_even_pct, the 2 or 3 facts that support it and the biggest risk. Be clear and direct, one professional to another. Give fewer than 3 only if there are not enough games with bets of 60¢ or less, and tell me how many there were.':
        'Dame siempre 3 apuestas, de partidos distintos, la mejor primero: nota, partido, apuesta y lado, precio (¢ y x), tu probabilidad, su break_even_pct, los 2 o 3 datos que la apoyan y el mayor riesgo. Háblame claro y directo, como un profesional a otro. Da menos de 3 solo si no hay suficientes partidos con apuestas de 60¢ o menos, y dime cuántos había.',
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
    'Both teams': 'Entre ambos',
    'Expected points between both teams': 'Puntos esperados entre ambos',
    'Expected goals between both teams': 'Goles esperados entre ambos',
    'Each team: the mean of what it scores and what the other allows. Uses the range picked above.':
        'Cada equipo: el promedio de lo que anota y lo que el otro recibe. Usa el rango elegido arriba.',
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
