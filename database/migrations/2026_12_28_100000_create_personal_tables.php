<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Personal (haberes) con los datos del SCO (docs/spec-personal-sco.md). Se llenan con personal:importar.
 * 'huella' es el resumen de los datos importados: permite saber si una fila cambió en el SCO.
 */
return new class extends Migration
{
    private const TABLAS = [
        'personal_codigos', 'personal_oficinas', 'personal_categorias', 'personal_tipos_inasistencia', 'personal_empleados',
        'personal_familiares', 'personal_novedades', 'personal_inasistencias', 'personal_horas_extras',
        'personal_importaciones', 'personal_rechazos', 'personal_revisiones',
    ];

    public function up(): void
    {
        $this->datos('personal_codigos', ['codigo'], function (Blueprint $table) {
            $table->unsignedInteger('codigo');
            $table->string('descripcion', 60)->nullable();
            $table->string('tipo', 5)->nullable();
            $table->decimal('porcentaje', 14, 2)->nullable();
            $table->decimal('monto', 14, 2)->nullable();
            $this->auditoria($table);
        });

        $this->datos('personal_oficinas', ['codigo', 'subcodigo'], function (Blueprint $table) {
            $table->unsignedInteger('codigo');
            $table->unsignedInteger('subcodigo');
            $table->string('nombre', 60)->nullable();
            $table->string('subnombre', 60)->nullable();
            $table->string('responsable', 60)->nullable();
        });

        $this->datos('personal_categorias', ['categoria'], function (Blueprint $table) {
            $table->unsignedInteger('categoria');
            foreach (['basico', 'hora_50', 'hora_100', 'minuto_50', 'minuto_100'] as $importe) {
                $table->decimal($importe, 14, 2)->nullable();
            }
        });

        $this->datos('personal_tipos_inasistencia', ['codigo'], function (Blueprint $table) {
            $table->unsignedInteger('codigo');
            $table->string('descripcion', 60)->nullable();
        });

        $this->datos('personal_empleados', ['situacion', 'legajo', 'estado'], function (Blueprint $table) {
            $this->persona($table);
            $table->string('estado', 10); // activo (demp) | pasivo (empbaj)
            $table->string('nombre', 100)->nullable();
            $table->date('fecha_nacimiento')->nullable();
            $table->string('sexo', 5)->nullable();
            $table->string('estado_civil', 20)->nullable();
            $table->string('tipo_documento', 10)->nullable();
            $table->string('documento', 20)->nullable();
            $table->string('cuil', 20)->nullable();
            $table->unsignedInteger('afiliado_ipss')->nullable();
            $table->string('domicilio', 100)->nullable();
            $table->string('telefono', 50)->nullable();
            $table->date('fecha_ingreso')->nullable();
            $table->string('resolucion_ingreso', 20)->nullable();
            $table->unsignedInteger('oficina')->nullable();
            $table->string('funcion', 60)->nullable();
            $table->string('titulo', 60)->nullable();
            $table->string('extension_horaria', 20)->nullable();
            $table->unsignedInteger('categoria')->nullable();
            $table->unsignedInteger('categoria_interina')->nullable();
            $table->unsignedInteger('categoria_complemento')->nullable();
            $table->string('observaciones', 100)->nullable();
            foreach (['anios', 'meses', 'dias'] as $parte) {
                $table->unsignedInteger("publicos_$parte")->default(0); // servicios reconocidos
            }
            $table->string('tarjeta', 20)->nullable();
            $table->decimal('haber_bruto', 14, 2)->nullable();
            $table->decimal('adicional', 14, 2)->nullable();
            $table->decimal('haber_liquido', 14, 2)->nullable();
            $table->string('aporte', 5)->nullable();
            $table->unsignedInteger('dias_licencia')->default(0);
            // Solo activos
            $table->string('codigo_postal', 10)->nullable();
            $table->string('contacto', 100)->nullable();
            $table->date('inicio_transitoriedad')->nullable();
            $table->date('inicio_permanencia')->nullable();
            $table->date('vencimiento')->nullable();
            $table->unsignedInteger('suboficina')->nullable();
            $table->string('funcion_observaciones', 100)->nullable();
            $table->decimal('titulo_porcentaje', 14, 2)->nullable();
            $table->unsignedInteger('dedicacion_funcional')->nullable();
            $table->unsignedInteger('extension_anterior')->nullable();
            $table->unsignedInteger('permanencia_categoria')->nullable();
            $table->date('permanencia_desde')->nullable();
            $table->date('permanencia_hasta')->nullable();
            $table->string('matricula', 20)->nullable();
            foreach (['anios', 'meses', 'dias'] as $parte) {
                $table->unsignedInteger("privados_$parte")->nullable();
            }
            $table->string('publicos_observaciones', 100)->nullable();
            $table->string('privados_observaciones', 100)->nullable();
            $table->boolean('vales')->nullable();
            $table->boolean('bono_maternal')->nullable();
            $table->text('licencias_adeudadas')->nullable(); // JSON {"2013": 10}; text para que MySQL no lo reordene
            $table->string('obra_social', 100)->nullable();
            $table->string('poliza', 40)->nullable();
            $table->string('aseguradora', 40)->nullable();
            // Solo pasivos
            $table->date('fecha_baja')->nullable();
            $table->string('resolucion_baja', 20)->nullable();
            $this->auditoria($table);
            // Vínculo con empleados de mitiv (sin FK: otra base). Lo pone SiRex, no viene del SCO.
            $table->unsignedBigInteger('mitiv_empleado_id')->nullable()->index();
        });

        $this->datos('personal_familiares', ['situacion', 'legajo', 'codigo', 'documento'], function (Blueprint $table) {
            $this->persona($table);
            $table->unsignedInteger('codigo');
            $table->string('documento', 20)->default('');
            $table->string('nombre', 100)->nullable();
            $table->date('fecha_nacimiento')->nullable();
            $table->string('sexo', 5)->nullable();
            $table->unsignedInteger('escolaridad')->nullable();
            $table->string('nivel', 20)->nullable();
            $table->string('grado', 20)->nullable();
            $table->boolean('inicio_escolar')->default(false);
            $table->boolean('fin_escolar')->default(false);
            $table->unsignedInteger('ayuda_escolar')->nullable();
            $table->decimal('monto_ayuda', 14, 2)->nullable();
            $table->unsignedInteger('familia_numerosa')->nullable();
            $table->unsignedInteger('hijo_menor')->nullable();
            $table->string('estado', 5)->nullable();
            $table->string('observaciones', 100)->nullable();
            $table->boolean('sin_empleado')->default(false);
            $this->auditoria($table);
        });

        $this->datos('personal_novedades', ['anio', 'mes', 'situacion', 'legajo', 'codigo'], function (Blueprint $table) {
            $table->unsignedSmallInteger('anio');
            $table->unsignedTinyInteger('mes');
            $this->persona($table);
            $table->unsignedInteger('codigo');
            $table->decimal('cantidad', 14, 2)->nullable();
            $table->decimal('monto', 14, 2)->nullable();
            $table->unsignedInteger('vence_anio')->nullable();
            $table->unsignedInteger('vence_mes')->nullable();
            $table->string('observaciones', 100)->nullable();
            $table->boolean('sin_empleado')->default(false);
            $table->boolean('codigo_desconocido')->default(false);
            $this->auditoria($table);
        });

        $this->datos('personal_inasistencias', ['situacion', 'legajo', 'fecha', 'codigo'], function (Blueprint $table) {
            $this->persona($table);
            $table->date('fecha');
            $table->unsignedInteger('codigo');
            $this->auditoria($table);
        });

        $this->datos('personal_horas_extras', ['situacion', 'legajo', 'fecha'], function (Blueprint $table) {
            $this->persona($table);
            $table->date('fecha');
            foreach (['horas_50', 'horas_100', 'minutos_50', 'minutos_100'] as $cantidad) {
                $table->unsignedInteger($cantidad)->default(0);
            }
            foreach (['importe_hora_50', 'importe_hora_100', 'importe_minuto_50', 'importe_minuto_100'] as $importe) {
                $table->decimal($importe, 14, 2)->nullable();
            }
            $this->auditoria($table);
        });

        Schema::connection('mysql_admin')->create('personal_importaciones', function (Blueprint $table) {
            $table->id();
            $table->string('servidor', 20);
            $table->date('fecha_datos');
            $table->unsignedBigInteger('user_id')->nullable(); // null = por consola
            $table->json('resultado'); // tabla => cantidades
            $table->json('avisos'); // tabla => motivo => cantidad
            $table->timestamps();
        });

        // Filas que no entraron, o que entraron con algún dato vacío, en la última importación.
        Schema::connection('mysql_admin')->create('personal_rechazos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('importacion_id')->index();
            $table->string('tabla', 20);
            $table->unsignedInteger('linea');
            $table->string('motivo', 100);
            $table->string('gravedad', 10); // rechazada | aviso
            $table->text('fila');
        });

        Schema::connection('mysql_admin')->create('personal_revisiones', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 80)->unique();
            $table->string('campo', 20);
            $table->string('valor_sco')->nullable();
            $table->string('valor_mitiv')->nullable();
            $table->string('nota')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABLAS) as $tabla) {
            Schema::connection('mysql_admin')->dropIfExists($tabla);
        }
    }

    /** @param  list<string>  $clave */
    private function datos(string $tabla, array $clave, Closure $columnas): void
    {
        Schema::connection('mysql_admin')->create($tabla, function (Blueprint $table) use ($clave, $columnas) {
            $table->id();
            $columnas($table);
            $table->char('huella', 32);
            $table->timestamps();
            $table->unique($clave);
        });
    }

    private function persona(Blueprint $table): void
    {
        $table->string('situacion', 5);
        $table->unsignedInteger('legajo');
    }

    /** Quién y cuándo tocó la fila en el SCO. */
    private function auditoria(Blueprint $table): void
    {
        $table->unsignedInteger('operador')->nullable();
        $table->date('modificado_sco')->nullable();
    }
};
