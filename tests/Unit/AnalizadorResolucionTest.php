<?php

use App\Services\Resoluciones\AnalizadorResolucion;

function analizar(string $texto): array
{
    return (new AnalizadorResolucion)->analizar($texto);
}

test('Cancelaciones: detecta el tipo y rescata los datos principales', function () {
    $r = analizar("S.M. de Tucumán, 20 de mayo de 2026\n Expte. N° 1234/440-2026\n RESOLUCION N° 55/2026\n VISTO,\n las presentes actuaciones mediante las cuales se solicita la Cancelación Definitiva y Levantamiento de Hipoteca en 1º Grado, correspondiente a la vivienda identificada como\n MANZANA 12 -\n LOTE 7\n DEL BARRIO Los Aromos\n CONSIDERANDO:\n Que, a fs. 3 obra solicitud de Cancelación y Levantamiento de Hipoteca de la vivienda.\n Que, a fs. 9 obra informe del Departamento Recursos Financieros.\n Que, a fs. 14 glosa Dictamen Legal N° 3136/23, en el cual no se ofrecen objeciones.\n Art. 1º.- APROBAR la Cancelación Definitiva, que fuera otorgada a\n los Señores PÉREZ JUAN DNI N° 20.123.456 y GÓMEZ ANA DNI N° 21.654.321\n , en un todo de acuerdo.\n Art. 2º.- DISPONER el Levantamiento de Hipoteca, instrumentada en la Escritura Pública N° 88 de fecha 3 de marzo de 2010, pasada por ante RAMOS LUIS, Titular del Registro de Gobierno.");

    expect($r['tipo'])->toBe('Cancelaciones')
        ->and($r['datos'])->toMatchArray([
            'num_exp' => '1234/440-2026',
            'num_res' => '55/2026',
            'fecha_res' => '2026-05-20',
            'manzana' => '12',
            'lote' => '7',
            'nombre_barrio' => 'Los Aromos',
            'num_foja_solicitud' => '3',
            'num_foja_informe' => '9',
            'num_foja_dictamen' => '14',
            'nombre_titular' => 'PÉREZ JUAN',
            'dni_titular' => '20.123.456',
            'nombre_cotitular' => 'GÓMEZ ANA',
            'dni_cotitular' => '21.654.321',
            'num_escritura' => '88',
            'nombre_escribano' => 'RAMOS LUIS',
        ]);
});

test('Rescisiones se distingue por la falta de pago y el acta de tenencia', function () {
    $r = analizar('RESOLUCION N° 70/2026 VISTO, estas actuaciones relacionadas con la vivienda MANZANA 3 - CASA 9 CONSIDERANDO: Que, la falta de pago por parte de los titulares se encuadra en el incumplimiento que habilita a dejar sin efecto el Acta de Tenencia y Uso Provisorio y exigir el inmediato desalojo de la unidad.');

    expect($r['tipo'])->toBe('Resciciones')
        ->and($r['datos']['num_res'])->toBe('70/2026');
});

test('Transferencia y Transferencia-Cancelación no se confunden', function () {
    $transferencia = analizar('VISTO, estas actuaciones mediante las cuales se solicita autorización de transferencia de la unidad habitacional. Que, a fs. 5 se encuentra adjunto el Boleto de Venta. Art. 1º.- APROBAR la transferencia de la unidad.');
    $conCancelacion = analizar('VISTO, estas actuaciones mediante las cuales se solicita autorización de Transferencia y aprobación de Cancelación de la unidad habitacional. Art. 1º.- APROBAR la Transferencia de la unidad.');

    expect($transferencia['tipo'])->toBe('Transferencias')
        ->and($conCancelacion['tipo'])->toBe('Transferencia-Cancelacion');
});

test('Transferencias: separa titular anterior y titular nuevo', function () {
    $r = analizar('RESOLUCION N° 9/2026 se solicita autorización de transferencia de la unidad habitacional. Que, fue asignada a los Señores LOPEZ MARIA DNI N° 11.111.111 y DIAZ PEDRO DNI N° 22.222.222 Que, el Boleto de Venta a favor de la Señora SUAREZ ROSA DNI N° 33.333.333. Art. 1º.- APROBAR la transferencia.');

    expect($r['tipo'])->toBe('Transferencias')
        ->and($r['datos'])->toMatchArray([
            'nombre_titular_anterior' => 'LOPEZ MARIA',
            'dni_titular_anterior' => '11.111.111',
            'nombre_cotitular_anterior' => 'DIAZ PEDRO',
            'nombre_titular_nuevo' => 'SUAREZ ROSA',
            'dni_titular_nuevo' => '33.333.333',
        ]);
});

test('Aplicar pago: toma monto, cuotas y código', function () {
    $r = analizar('INSTITUTO PROVINCIAL DE VIVIENDA Aplicar Pago SR. JEFE DEPARTAMENTO COMPUTOS ING. GARCIA JORGE: REF.: APLICAR PAGO - CODIGO (4567) Remito las presentes actuaciones a fin que se proceda a aplicar al CODIGO (4567) EL pago especial de $ 12.345,67 a las 6 cuotas adeudadas según ESTADO DE DEUDA.');

    expect($r['tipo'])->toBe('AplicarPagos')
        ->and($r['datos'])->toMatchArray(['codigo_pago' => '4567', 'monto' => '12345.67', 'cuotas_adeudadas' => '6', 'jefe_computos' => 'GARCIA JORGE']);
});

test('Reconocimiento de cuota: distingue pagada dos veces de pagada y no cargada', function () {
    $dos = analizar('Reconocimiento de Cuota Pagada Dos Veces. Me dirijo a Ud. a los fines de que se realice el reconocimiento de la cuota pagada DOBLEMENTE. El/la que suscribe: ROMERO LUCIA DNI N°: 30.555.666 en su carácter de adjudicatario');
    $noCargada = analizar('Reconocimiento de Cuota Pagada y No Cargada. Me dirijo a Ud. a los fines de que se realice el reconocimiento de la cuota pagada y NO CARGADA segun la planilla.');

    expect($dos['tipo'])->toBe('ReconocimientoCuotaPagadaDosVeces')
        ->and($dos['datos'])->toMatchArray(['quien_suscribe' => 'ROMERO LUCIA', 'dni_suscribe' => '30.555.666'])
        ->and($noCargada['tipo'])->toBe('ReconocimientoCuotaPagadaNoCargada');
});

test('un texto que no es ninguna resolución conocida no devuelve tipo ni datos', function () {
    $r = analizar('Receta de empanadas tucumanas: carne cortada a cuchillo, cebolla de verdeo, comino y pimentón.');

    expect($r)->toBe(['tipo' => null, 'datos' => []]);
});

test('lee una cancelación real: palabras cortadas, manzana con letra, Señora y barrio entre comillas', function () {
    $texto = "S.M.de Tucumán,\nExpte. N° 10241/440-2025.-\nR E S O L U C I O N N ° .\n"
        ."VISTO, la Cance-\nlación Definitiva y Levantamiento de Hipoteca en 2º Grado, correspondiente a la vivienda identificada como Manzana C - UNIDAD 03 DEL BARRIO “200 VIVIENDAS EN YERBA BUENA ”; y\nCONSIDERANDO:\n"
        ."Art.1°.-APROBAR la Cancelación Definitiva de la vivienda identificada como MANZANA C - UNIDAD 03 que fuera otorgada a la Se-\nñora MARIA LAURA APUD DNI Nº 21.745.752, en un todo de acuerdo a lo informado.-\n"
        .'Art.2°.-Resolución Nº 185/2017 citada.';

    $r = (new AnalizadorResolucion)->analizar($texto);

    expect($r['tipo'])->toBe('Cancelaciones')
        ->and($r['datos']['num_exp'])->toBe('10241/440-2025')
        ->and($r['datos']['manzana'])->toBe('C')
        ->and($r['datos']['nombre_barrio'])->toBe('200 VIVIENDAS EN YERBA BUENA')
        ->and($r['datos']['nombre_titular'])->toBe('MARIA LAURA APUD')
        ->and($r['datos']['dni_titular'])->toBe('21.745.752')
        ->and($r['datos'])->not->toHaveKey('num_res'); // el número del encabezado está en blanco: la 185/2017 es otra resolución
});

test('"TOMAR RAZÓN" (oficio judicial / venta) no se toma por Cancelación aunque mencione la cancelación', function () {
    expect(analizar('VISTO, el oficio judicial ... Cancelación Definitiva y Levantamiento de Hipoteca ... R E S U E L V E : Art.1°.-TOMAR RAZON de la Resolución de fecha 29 de abril de 2026 recaída en el juicio caratulado ...')['tipo'])->toBeNull()
        ->and(analizar('R E S U E L V E : Art.1°.-APROBAR la Cancelación Definitiva y Levantamiento de Hipoteca de la vivienda')['tipo'])->toBe('Cancelaciones');
});

test('reconoce los tipos nuevos aunque también hablen de cancelación o de tomar razón', function () {
    expect(analizar('Que, el Lote se encuentra condonado por Ley con la conformidad. Ley Nº 8042/2008. Art.1°.-APROBAR la Cancelación Definitiva del Lote')['tipo'])->toBe('Cancelacion8042')
        ->and(analizar('VISTO la Cancelación Definitiva, por aplicación del Beneficio de Fondo de Reserva por Fallecimiento. Certificado de Defunción')['tipo'])->toBe('CancelacionFondoReserva')
        ->and(analizar('Que, mediante oficio librado por la Oficina de Gestión Asociada se solicita. R E S U E L V E Art.1°.-TOMAR RAZON de la Resolución. Art.3°.-APROBAR la Cancelación Definitiva')['tipo'])->toBe('OficioJudicial')
        ->and(analizar('Art.1°.-ADJUDICAR: la unidad habitacional. Art.2°.-APROBAR el Precio Definitivo de la vivienda. Art.3°.-APROBAR el Plan de Pagos que consta de 360 cuotas')['tipo'])->toBe('Adjudicacion');
});

test('Cancelaciones: reconoce si es un Plan o un Barrio, Casa o Lote, y la resolución de transferencia', function () {
    $plan = analizar('VISTO, la Cancelación Definitiva, correspondiente a la vivienda identificada como MANZANA M - CASA 10 DEL PLAN "76 VIVIENDAS E INFRAESTRUCTURA EN SAN MIGUEL", en el marco de la Reglamentación. R E S U E L V E Art.1°.-APROBAR la Cancelación Definitiva, la cual fuera transferida mediante Resolución N° 6560/440/2011 y su Rectificatoria Resolución N° 3936/12 a favor de la Señora JORGELINA RIQUELME DNI N° 16.176.397, en un todo de acuerdo');
    $barrio = analizar('VISTO, la Cancelación Definitiva y Levantamiento de Hipoteca, MANZANA B - LOTE 6A DEL BARRIO "16 DE JUNIO", R E S U E L V E Art.1°.-APROBAR la Cancelación Definitiva y Levantamiento de Hipoteca');

    expect($plan['tipo'])->toBe('Cancelaciones')
        ->and($plan['datos'])->toMatchArray([
            'conjunto' => 'PLAN', 'nombre_barrio' => '76 VIVIENDAS E INFRAESTRUCTURA EN SAN MIGUEL', 'tipo_unidad' => 'CASA',
            'num_res_transferencia' => '6560/440/2011', 'num_res_rectificatoria' => '3936/12',
        ])
        ->and($barrio['datos'])->toMatchArray(['conjunto' => 'BARRIO', 'nombre_barrio' => '16 DE JUNIO', 'tipo_unidad' => 'LOTE'])
        ->and($barrio['datos'])->not->toHaveKey('num_res_transferencia');
});

test('Cancelación sin hipoteca: se reconoce por la reglamentación, y no si habla de levantar la hipoteca', function () {
    $texto = 'VISTO, la Cancelación Definitiva, correspondiente a la vivienda identificada como MANZANA M - CASA 10 DEL PLAN "76 VIVIENDAS", en el marco de la Reglamentación de Cancelación Definitiva de Viviendas No Escrituradas, aprobada mediante Resolución N° 185/2017 y su modificatoria 779/2017; y CONSIDERANDO: Que, a fs. 21 obra informe del Departamento Recursos Financieros donde consta que la vivienda se encuentra cancelada con la conformidad dada por la Dirección de Área de Recupero y Regularizacion Dominial, en fecha 30/07/2026 a fs. 22. R E S U E L V E Art.1°.-APROBAR la Cancelación Definitiva de la unidad habitacional, la cual fuera adjudicada a la Señora JORGELINA RIQUELME DNI N° 16.176.397, en un todo de acuerdo';
    $r = analizar($texto);

    expect($r['tipo'])->toBe('CancelacionSinHipoteca')
        ->and($r['datos'])->toMatchArray(['fecha_cancelacion' => '2026-07-30', 'num_foja_darrd' => '22', 'trato_titular' => 'Señora', 'nombre_titular' => 'JORGELINA RIQUELME'])
        ->and(analizar($texto.' Art.2°.-DISPONER el Levantamiento de Hipoteca en 1º Grado')['tipo'])->toBe('Cancelaciones')
        ->and(analizar(str_replace('la Señora JORGELINA RIQUELME DNI N° 16.176.397', 'el Señor JUAN PEREZ DNI N° 1.000.000', $texto))['datos']['trato_titular'])->toBe('Señor')
        ->and(analizar(str_replace('la Señora JORGELINA RIQUELME DNI N° 16.176.397', 'los Señores JUAN PEREZ DNI N° 1.000.000 y ANA GOMEZ DNI N° 2.000.000', $texto))['datos'])->not->toHaveKey('trato_titular');
});
