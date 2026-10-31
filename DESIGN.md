---
name: SiRex
description: Sistema de expedientes, resoluciones y RRHH del IPV Tucumán.
colors:
  ipv-blue: "#00519e"
  ipv-blue-dark: "#003d7a"
  ipv-blue-light: "#8fc1ee"
  ipv-gold: "#ffb81a"
  ipv-gold-light: "#ffce63"
  ipv-gold-ink: "#7a5200"
  ipv-magenta: "#cf2972"
  ipv-magenta-light: "#ff9dc0"
  ipv-magenta-dark: "#a8215d"
  ok-green: "#059669"
  ink: "#1f2937"
  ink-dark: "#e5e9ee"
  paper: "#ffffff"
  night: "#0f1720"
  night-panel: "#141c26"
  primary-dark-mode: "#1a6fc4"
typography:
  headline:
    fontFamily: "Instrument Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.5rem"
    fontWeight: 600
    lineHeight: 1.25
  title:
    fontFamily: "Instrument Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 600
    lineHeight: 1.4
  body:
    fontFamily: "Instrument Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 400
    lineHeight: 1.45
  label:
    fontFamily: "Instrument Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.75rem"
    fontWeight: 600
    letterSpacing: "0.01em"
  eyebrow:
    fontFamily: "Instrument Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.75rem"
    fontWeight: 600
    letterSpacing: "0.05em"
rounded:
  field: "10px"
  card: "14px"
  panel: "16px"
  modal: "18px"
  pill: "999px"
spacing:
  xs: "4px"
  sm: "8px"
  md: "12px"
  lg: "16px"
  xl: "20px"
components:
  button-primary:
    backgroundColor: "{colors.ipv-blue}"
    textColor: "{colors.paper}"
    rounded: "{rounded.field}"
    padding: "8px 18px"
  button-primary-hover:
    backgroundColor: "{colors.ipv-blue-dark}"
  button-danger:
    backgroundColor: "{colors.ipv-magenta}"
    textColor: "{colors.paper}"
    rounded: "{rounded.field}"
    padding: "8px 18px"
  button-danger-hover:
    backgroundColor: "{colors.ipv-magenta-dark}"
  button-small:
    rounded: "{rounded.field}"
    padding: "6px 12px"
  field:
    backgroundColor: "{colors.paper}"
    textColor: "{colors.ink}"
    rounded: "{rounded.field}"
    padding: "8px 12px"
  chip-on:
    backgroundColor: "{colors.ipv-blue}"
    textColor: "{colors.paper}"
    rounded: "{rounded.pill}"
    padding: "6px 13px"
  counter-badge:
    backgroundColor: "{colors.ipv-gold}"
    textColor: "{colors.ipv-gold-ink}"
    rounded: "{rounded.pill}"
    padding: "0 6px"
---

# Design System: SiRex

## Overview

**Creative North Star: "La oficina luminosa"**

SiRex es una oficina pública moderna: clara, ordenada y amable para pasar la jornada entera adentro. La luz la pone un fondo blanco con dos manchas azules muy suaves; sobre él flotan paneles de vidrio esmerilado que dejan adivinar el fondo sin competir con el contenido. El azul institucional del IPV ordena todo lo que se puede tocar; el dorado avisa que algo espera; el magenta marca lo que salió mal o no tiene vuelta atrás.

Es una herramienta de trabajo (modo Operate): la densidad es media, la tipografía es una sola sans neutra y la jerarquía sale del peso y del tamaño, no de colores nuevos. El carácter institucional vive en los detalles: el filo dorado-azul arriba de cada ventana, los logos oficiales en lo impreso, el voseo en cada texto. Los componentes son firmes y claros: botones sólidos, bordes visibles, estados evidentes.

El modo oscuro es plano (sin manchas de color), azul noche, con el mismo vidrio más tenue.

**Key Characteristics:**
- Paneles de vidrio esmerilado sobre fondo luminoso, en claro y en oscuro.
- Azul IPV para acciones; dorado solo para "algo te espera"; magenta solo para error, rechazo o peligro.
- Una sola familia tipográfica (Instrument Sans), jerarquía por peso.
- Filo institucional dorado → azul en ventanas y avisos destacados.
- Movimiento corto y funcional (entradas de 180–240 ms), respetando reduced-motion.

## Colors

Paleta institucional del IPV con tres acentos de rol fijo sobre neutros tinta y papel.

### Primary
- **Azul IPV** (ipv-blue): botones primarios, pestaña o chip activo, foco de campos, enlaces, íconos de ventanas. En oscuro el botón primario usa un azul más claro (primary-dark-mode) y los textos de acento, el azul cielo (ipv-blue-light).
- **Azul IPV profundo** (ipv-blue-dark): hover del primario, títulos en hojas impresas.

### Secondary
- **Dorado IPV** (ipv-gold): contadores, insignias de "por atender", latido de avisos, el extremo izquierdo del filo institucional. Su texto siempre va en tinta dorada (ipv-gold-ink), nunca en blanco.

### Tertiary
- **Magenta IPV** (ipv-magenta): errores de validación, motivo de rechazo, botón de peligro (eliminar, rechazar), chip "Rechazada". En oscuro, el texto pasa a magenta claro (ipv-magenta-light).
- **Verde confirmación** (ok-green): solo confirmaciones positivas y el pulso de "en línea".

### Neutral
- **Tinta** (ink): texto principal en claro; los secundarios son la misma tinta al 75 %, 60 % y 55 % de opacidad.
- **Tinta clara** (ink-dark): texto principal en oscuro, con la misma escala de opacidades.
- **Papel** (paper): fondo de la aplicación y de los campos.
- **Noche** (night) y **Panel noche** (night-panel): fondo del modo oscuro y de listas desplegables nativas.

### Named Rules
**The Three Voices Rule.** Azul = podés hacer algo; dorado = algo te espera; magenta = algo salió mal o es peligroso. Ningún otro color de acento entra sin un rol nuevo acordado. Única excepción: el ítem activo del menú lateral va en dorado (marca "estás acá" y es identidad del menú).

**The Ink Opacity Rule.** Los grises son la tinta con opacidad (75/60/55/45 %), no grises nuevos. Así el texto secundario hereda el matiz azulado del sistema.

## Typography

**Display Font:** Instrument Sans (con ui-sans-serif, system-ui)
**Body Font:** Instrument Sans
**Label/Mono Font:** monoespaciada del sistema solo para números de expediente.

**Character:** una sans humanista neutra, cómoda en tamaños chicos; la personalidad la ponen el peso y el voseo, no la fuente.

### Hierarchy
- **Headline** (600, 1.5rem, 1.25): título de cada pantalla ("Bandeja de resoluciones").
- **Title** (600, 1rem, 1.4): título de fila o de tarjeta ("Resolución 999/2026").
- **Body** (400, 0.875rem, 1.45): contenido de filas, descripciones, campos.
- **Label** (600, 0.75rem, 0.01em): etiquetas de campos, botones chicos, metadatos de fila.
- **Eyebrow** (600, 0.75rem, 0.05em, MAYÚSCULAS): rótulo sobre un título ("CORREGIR RESOLUCIÓN"), secciones del menú.

### Named Rules
**The Number Is Data Rule.** Los números de expediente van en monoespaciada; todo lo demás, en Instrument Sans.

## Layout

Menú lateral de vidrio a la izquierda (16.5 rem en escritorio, barra de íconos plegable desde 1024 px, cajón en celular) y contenido a la derecha con márgenes de 16–20 px. Las pantallas se arman como pila vertical con 16–20 px entre bloques: encabezado (título + una línea de ayuda), filtros o pestañas en chips, y un panel de vidrio con la lista. Las filas de lista son flexibles: en celular apilan datos y acciones, desde 640 px las acciones van a la derecha. Los filtros pasan de una columna a una grilla de 2 y luego 5 columnas en pantallas anchas.

## Elevation & Depth

Profundidad por vidrio y sombra suave azulada, no por capas opacas. Las tarjetas flotan con una sombra difusa del azul institucional más un brillo interior de 1 px arriba; al pasar el mouse aparece una luz radial que sigue al puntero. Las ventanas son la superficie más alta: casi opacas, con sombra profunda y fondo azul desenfocado detrás.

### Shadow Vocabulary
- **Vidrio de tarjeta** (`box-shadow: 0 8px 32px rgba(0, 81, 158, 0.10), inset 0 1px 0 rgba(255, 255, 255, 0.5)`): paneles y listas.
- **Ventana** (`box-shadow: 0 24px 60px -12px rgba(0, 20, 40, 0.45), 0 4px 14px rgba(0, 20, 40, 0.12)`): modales y cuadros de confirmación.
- **Botón sólido** (`box-shadow: 0 1px 2px rgba(0, 61, 122, 0.35), inset 0 1px 0 rgba(255, 255, 255, 0.18)`): primario y peligro.

### Named Rules
**The Glass Stays Rule.** El vidrio esmerilado es identidad: las correcciones lo conservan. Lo que se ajusta para legibilidad es la opacidad del panel, nunca se reemplaza por bloques opacos.

## Shapes

Esquinas generosas y consistentes: campos y botones 10 px, tarjetas 14 px, paneles de lista 16 px, ventanas 18 px, chips y contadores en píldora. Bordes de 1 px en azul al 15–22 % de opacidad (blanco al 10–16 % en oscuro). El filo institucional es una franja de 3 px con degradé dorado → azul en el borde superior de ventanas y avisos destacados; en ventanas de peligro el degradé es magenta.

## Components

### Buttons
Firmes y claros.
- **Shape:** esquinas suaves (10 px), texto 600.
- **Primary:** azul IPV con texto blanco, 8 × 18 px; hover azul profundo; al presionar se achica a 97 %.
- **Secondary:** transparente con borde azul al 22 %, texto tinta 80 %; hover con velo gris al 4 %.
- **Danger:** magenta con texto blanco; hover magenta oscuro.
- **Small:** 6 × 12 px y texto 0.75 rem, para acciones dentro de filas.

### Chips (pestañas y filtros)
- **Style:** píldora con borde azul al 15 %, fondo blanco al 70 %, ícono + texto 500.
- **State:** activo en azul IPV sólido con texto blanco; un contador dorado al lado si hay pendientes.

### Cards / Containers
- **Corner Style:** 14–16 px.
- **Background:** blanco al 45 % con desenfoque de 24 px (blanco al 6 % en oscuro).
- **Shadow Strategy:** Vidrio de tarjeta (ver Elevation).
- **Border:** ninguno; separadores internos de 1 px azul al 8 %.
- **Internal Padding:** 16 × 20 px por fila.

### Inputs / Fields
- **Style:** borde azul al 20 %, fondo blanco al 90 %, 10 px de radio, 8 × 12 px.
- **Focus:** borde azul IPV y anillo de 3 px azul al 18 %.
- **Error / Disabled:** mensaje magenta de 0.75 rem debajo; deshabilitado con velo gris al 3.5 %.

### Navigation
- **Style:** ítems de 0.875 rem/500 con ícono en cuadro de 34 px y radio de 14 px; hover con velo azul al 6 %; activo con el ícono en azul. Los subítems cuelgan de una línea vertical y llevan contador dorado si hay algo por atender.

### Ventana (modal)
Cabeza con ícono en cuadro de 40 px (azul, oro o magenta según el tono), título y subtítulo; cuerpo con campos; pie con secundario a la izquierda y la acción principal a la derecha. Filo institucional arriba.

### Toast
Arriba a la derecha, con ícono de color según tipo (éxito, error, advertencia, aviso), título opcional en negrita, botón azul para ir a la pantalla y barra de tiempo inferior. Se pausa con el mouse.

## Do's and Don'ts

### Do:
- **Do** usar azul IPV para la acción principal de cada pantalla y dejar el resto en secundario.
- **Do** reservar el dorado para contadores y avisos de "por atender", con texto en tinta dorada.
- **Do** mostrar errores, rechazos y acciones destructivas en magenta, con texto que explique qué pasó.
- **Do** mantener el vidrio esmerilado en tarjetas, menú y paneles, en claro y en oscuro.
- **Do** escribir en voseo, corto y sin tecnicismos ("Corregila y reenviala").
- **Do** respetar `prefers-reduced-motion` en toda animación nueva.

### Don't:
- **Don't** sumar acentos fuera de azul, dorado, magenta y verde de confirmación.
- **Don't** poner texto blanco sobre dorado.
- **Don't** reemplazar el vidrio por bloques opacos para "limpiar" una pantalla.
- **Don't** mostrar botones o datos que el permiso del usuario no habilita.
- **Don't** usar una segunda familia tipográfica en la interfaz.
