<?php

return [

    // Pases entre oficinas dentro de SiRex (bandeja "Entrantes", "Realizar pase").
    // Desactivado: los pases oficiales se hacen en el sistema viejo y SiRex los muestra
    // desde mitivdb. El código queda por si en el futuro SiRex reemplaza al viejo.
    'pases_internos' => (bool) env('SIREX_PASES_INTERNOS', false),

    // Pases de resoluciones entre oficinas (bandeja Entrantes / Pendientes / Enviados de Resoluciones).
    // Encendido: las resoluciones viven solo en SiRex, no chocan con el sistema viejo.
    'pases_resoluciones' => (bool) env('SIREX_PASES_RESOLUCIONES', true),

    // Días sin movimiento a partir de los cuales un expediente se considera demorado.
    'dias_demora' => (int) env('SIREX_DIAS_DEMORA', 30),

    // Solo cuentan como "activos" (y pueden estar demorados) los expedientes que llegaron
    // a la oficina en este período. Lo anterior se considera archivo histórico.
    'dias_actividad' => (int) env('SIREX_DIAS_ACTIVIDAD', 365),

    // Módulo RRHH (docs/spec-modulo-rrhh.md). Fuente de datos: 'mitiv' = consulta de solo
    // lectura del sistema viejo (fase 1). 'sirex' = tablas propias (fase 2, aún no disponible).
    'rrhh_fuente' => env('SIREX_RRHH_FUENTE', 'mitiv'),

    // Regla de entrada del IPV: hasta la tolerancia es presente (la del horario del empleado o
    // esta si no trae); pasada la tolerancia es llegada tarde; pasado el límite, cuenta como falta.
    'rrhh_tolerancia_minutos' => (int) env('SIREX_RRHH_TOLERANCIA', 10),
    'rrhh_limite_falta_minutos' => (int) env('SIREX_RRHH_LIMITE_FALTA', 30),
    // Ingreso sin egreso es falta: tiene que haber una fichada desde N minutos antes del fin del horario. Se evalúa
    // pasados ESPERA minutos del fin (para no marcar falta mientras todavía puede fichar la salida).
    'rrhh_egreso_margen_minutos' => (int) env('SIREX_RRHH_EGRESO_MARGEN', 60),
    'rrhh_egreso_espera_minutos' => (int) env('SIREX_RRHH_EGRESO_ESPERA', 30),
    // Cada N llegadas tarde en el mes equivalen a una falta (3 tardanzas = 1 falta).
    'rrhh_tardanzas_por_falta' => (int) env('SIREX_RRHH_TARDANZAS_POR_FALTA', 3),
    // Situaciones laborales de mitiv que son contratados (locación de obra / de servicios): no les corresponden
    // vacaciones por antigüedad; solo los días que RRHH carga por resolución.
    'rrhh_situaciones_contratado' => array_map('intval', array_filter(explode(',', (string) env('SIREX_RRHH_SITUACIONES_CONTRATADO', '2,4')))),
    // Justificaciones de faltas desde Mi RRHH y días de vacaciones otorgados a contratados (tablas de SiRex).
    'rrhh_justificaciones' => (bool) env('SIREX_RRHH_JUSTIFICACIONES', false),
    // Horas devueltas (contratados que se quedan después de su horario): cada X minutos juntados en el mes RRHH
    // puede compensar una falta de ese mes. Un día cuenta si se quedó al menos 1 h, y suma como mucho 2 h.
    'rrhh_devolucion_minutos_por_falta' => (int) env('SIREX_RRHH_DEVOLUCION_MINUTOS_POR_FALTA', 300),
    'rrhh_devolucion_minimo_dia' => (int) env('SIREX_RRHH_DEVOLUCION_MINIMO_DIA', 60),
    'rrhh_devolucion_maximo_dia' => (int) env('SIREX_RRHH_DEVOLUCION_MAXIMO_DIA', 120),

    // Minutos sin latido ni fichadas (solo en horario laboral) para avisar que el lector de relojes
    // no carga. Debe superar el período del latido (30 min) más los cortes normales (hasta 60 min).
    'rrhh_reloj_alerta_minutos' => (int) env('SIREX_RRHH_RELOJ_ALERTA', 75),

    // Zona horaria de las fechas sin zona del sistema viejo (fichadas, horarios).
    'rrhh_zona_horaria' => env('SIREX_RRHH_ZONA', 'America/Argentina/Tucuman'),

    // Tipos de "ausencia" del sistema viejo que no son licencias sino regímenes que eximen de
    // fichar (planta justificada, jerárquicos, gabinete, retiro voluntario, ley sindical, etc.):
    // se muestran como "Justificado" y no como "Licencia". Ids de tipo_ausencias relevados el
    // 2026-10-07; RRHH puede ajustarlos con SIREX_RRHH_TIPOS_SIN_FICHAR=77,69,...
    'rrhh_tipos_sin_fichar' => array_map('intval', array_filter(explode(',', (string) env(
        'SIREX_RRHH_TIPOS_SIN_FICHAR', '77,69,80,62,76,65,78,130,138,132,148'
    )))),

    // Tipos de "ausencia" que no afectan la asistencia: solo marcan un período (ej. CONT, la
    // vigencia del contrato). Se ignoran y el día se calcula por fichadas: los contratados
    // fichan todos los días, sin marca es falta.
    'rrhh_tipos_ignorados' => array_map('intval', array_filter(explode(',', (string) env(
        'SIREX_RRHH_TIPOS_IGNORADOS', '131'
    )))),

    // Vacaciones (licencia anual ordinaria). El saldo lo calcula SiRex: la vista del sistema
    // viejo dejó de calcular en 2022. Cuentan como tomadas las ausencias de estos tipos (más
    // las de tipos con afecta_vacaciones) imputadas al período (ausencias.anio); los anticipos
    // son la ausencia "ANT DE VACACIONES" y la inasistencia "ANTICIPO DE LICENCIA".
    'rrhh_tipos_vacaciones' => array_map('intval', array_filter(explode(',', (string) env('SIREX_RRHH_TIPOS_VACACIONES', '96')))),
    'rrhh_tipos_anticipo_vacaciones' => array_map('intval', array_filter(explode(',', (string) env('SIREX_RRHH_TIPOS_ANTICIPO', '54')))),
    'rrhh_inasistencia_anticipo_id' => (int) env('SIREX_RRHH_INASISTENCIA_ANTICIPO', 5),

    // Las vacaciones del período X se toman durante el año X + desfase y vencen al terminar ese
    // año (confirmado por el usuario: en 2026 se gozan las del período 2025).
    'rrhh_vacaciones_desfase' => (int) env('SIREX_RRHH_VACACIONES_DESFASE', 1),

    // Agente de relojes dentro de SiRex (docs/spec-agente-relojes.md). Apagado por defecto: mientras
    // el lector viejo siga cargando fichadas no se enciende. Segundos de espera por operación.
    'relojes_activo' => (bool) env('SIREX_RELOJES_ACTIVO', false),
    'relojes_timeout' => (int) env('SIREX_RELOJES_TIMEOUT', 10),

    // Clave de comunicación de los relojes (0 = sin clave; los relojes igual piden autenticarse).
    'relojes_clave' => (int) env('SIREX_RELOJES_CLAVE', 0),

    // Días hacia atrás (desde la última fichada guardada) que se revisan al leer un reloj.
    'relojes_ventana_dias' => (int) env('SIREX_RELOJES_VENTANA_DIAS', 7),

    // Doble escritura en el sistema viejo (registros_reloj + latido). Apagada por defecto: antes de
    // encenderla hay que apagar el lector viejo. Usa una conexión aparte con un usuario acotado.
    'relojes_escribir_mitiv' => (bool) env('SIREX_RELOJES_ESCRIBIR_MITIV', false),
    'relojes_conexion_mitiv_escritura' => env('SIREX_RELOJES_CONEXION_MITIV', 'pgsql_mitiv_escritura'),
    'relojes_ventana_mitiv_dias' => (int) env('SIREX_RELOJES_VENTANA_MITIV_DIAS', 3),

    // El sistema viejo exige un latido de su lector cada 30 minutos como máximo: se renueva si pasaron más de estos.
    'relojes_latido_minutos' => (int) env('SIREX_RELOJES_LATIDO_MINUTOS', 20),

    // Diferencia máxima tolerada entre la hora del reloj y la real antes de alertar.
    'relojes_desvio_max_segundos' => (int) env('SIREX_RELOJES_DESVIO_MAX', 300),

    // Pedido de licencias desde Mi RRHH (spec 7 bis). Apagado por defecto. Los tipos que
    // permiten pedir con fecha pasada aceptan hasta estos días hacia atrás.
    'rrhh_pedidos' => (bool) env('SIREX_RRHH_PEDIDOS', false),
    'rrhh_pedido_dias_retro' => (int) env('SIREX_RRHH_PEDIDO_DIAS_RETRO', 30),

    // Tipos de inasistencia del sistema viejo que genera su proceso de reloj.
    'rrhh_tipo_ausente_id' => (int) env('SIREX_RRHH_TIPO_AUSENTE', 82),
    'rrhh_tipo_tarde_id' => (int) env('SIREX_RRHH_TIPO_TARDE', 7),

    // Módulo Personal (haberes) con los datos del SCO (docs/spec-personal-sco.md): 'apagado' | 'consulta' (solo
    // lectura, con importación periódica) | 'carga' (Personal carga en SiRex). Otro valor equivale a apagado.
    'personal_modo' => env('SIREX_PERSONAL_MODO', 'apagado'),

    // Seguridad: pedidos por minuto por usuario con sesión (sin sesión, la tercera parte por IP).
    // Cada tecla de una búsqueda en vivo cuenta como un pedido: no bajarlo de ~120.
    'limite_peticiones' => (int) env('SIREX_LIMITE_PETICIONES', 300),

    // Proxies de confianza (Nginx/Apache delante de la app): IP o rangos separados por coma. Solo de ellos se
    // toma X-Forwarded-For para saber la IP real (auditoría, límites por IP). Vacío: se usa la IP de la conexión.
    // Nunca '*': cualquiera podría falsificar su IP y saltear los límites de ingreso.
    'proxies_confiables' => array_values(array_filter(array_map('trim', explode(',', (string) env('SIREX_PROXIES_CONFIABLES', ''))))),

];
