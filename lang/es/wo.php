<?php

return [
    'work_orders' => 'Órdenes de trabajo',
    'work_order' => 'Orden de trabajo',
    'code' => 'N° de orden',
    'type' => 'Tipo',
    'preventive' => 'Preventiva',
    'corrective' => 'Correctiva',
    'inspection' => 'Inspección',
    'service_tier' => 'Nivel de servicio',
    // El número de orden no es mantenimiento preventivo por horómetro: es
    // reparación correctiva o upgrade (pedido del cliente 2026-09-22).
    'service_tier_repair' => 'Reparación',
    'service_tier_upgrade' => 'Mejora / Upgrade',
    'open' => 'Abierta',
    'assigned' => 'Asignada',
    'in_progress' => 'En proceso',
    'completed' => 'Completada',
    'cancelled' => 'Cancelada',
    'priority' => 'Prioridad',
    'low' => 'Baja',
    'normal' => 'Normal',
    'high' => 'Alta',
    'urgent' => 'Urgente',
    'assigned_to' => 'Asignada a',
    'execution_mode' => 'Modalidad',
    'workshop' => 'Taller',
    // Era la única cadena idéntica en los dos idiomas (barrido 2026-07-28).
    // "En obra" es como lo dice la gente de campo de DP; se conserva el
    // "on-site" entre paréntesis porque así figura en los papeles del cliente.
    'onsite' => 'En obra (on-site)',
    'description_help' => 'Describe qué tipo de tarea se realizará.',
    'opened_at' => 'Abierta el',
    'completed_at' => 'Completada el',
    'execution' => 'Ejecución y costo',
    'labor_hours' => 'Horas de mano de obra',
    'parts_cost' => 'Costo de repuestos',
    'cost_help' => 'Solo visible para Taller, Administrador y Gerencia.',
    'resolution' => 'Resolución',
    'empty_heading' => 'Aún no hay órdenes de trabajo',
    'empty_desc' => 'Las órdenes se abren automáticamente cuando una máquina necesita servicio, o puedes crear una manualmente.',

    // Checklist
    'preload_checklist' => 'Precargar checklist',
    'preload_checklist_confirm' => 'Esto cargará todos los ítems de la plantilla de checklist activa que aún no estén en esta orden de trabajo.',

    // Partes
    'parts_used' => 'Partes usadas',
    'catalog_part' => 'Parte del catálogo',
    'catalog_part_help' => 'Opcional: elige una parte del catálogo de esta máquina para autocompletar el N° de parte.',
    'part_number' => 'N° de parte',
    'quantity' => 'Cant.',
    'unit_cost' => 'Costo unitario',
    'subtotal' => 'Subtotal',
    'parts_empty_heading' => 'Aún no hay partes registradas',
    'parts_empty_desc' => 'Registra las partes usadas y su costo para comparar precios entre proveedores.',

    // Adjuntos
    'attachments' => 'Fotos y facturas',
    'attachment_type' => 'Tipo',
    'photo' => 'Foto',
    'invoice' => 'Factura',
    'file' => 'Archivo',
    'download' => 'Descargar',
    'add_part' => 'Agregar parte',
    'attachments_empty_heading' => 'Aún no hay adjuntos',
    'attachments_empty_desc' => 'Sube fotos de la reparación o facturas de proveedores (imágenes o PDF).',
    'invalid_upload_extension' => 'Este archivo no tiene una extensión permitida.',
    'invalid_upload_name' => 'El nombre del archivo no es válido.',

    // Cierre
    'complete' => 'Completar',
    'complete_confirm' => 'Esto cierra la orden de trabajo. Si es preventiva, se reiniciará el ciclo de servicio de la máquina y se resolverá su alerta de servicio abierta.',
    'assigned_to_help' => 'Solo aparecen los usuarios que pueden ejecutar órdenes de trabajo.',
    'field_report' => 'Reporte de campo asociado',
    'field_report_help' => 'Opcional. Solo se listan los reportes de la máquina elegida arriba, del más reciente al más viejo.',
    'hours_at_open' => 'Horas al abrir',
    'miles_at_open' => 'Millas al abrir',
    'miles_at_open_help' => 'Lectura del odómetro al abrir la OT. Si se deja vacío se toman las millas actuales de la máquina. Es el único dato con el que se puede cerrar el servicio de una máquina sin odómetro cargado.',
    'hours_at_open_help' => 'Horas del horómetro al abrir la OT. Si se deja vacío se toman las horas actuales de la máquina. Es el único dato con el que se puede cerrar el servicio de una máquina sin horómetro cargado.',
    'cannot_complete_no_hours' => 'No se puede completar sin horas de servicio',
    'cannot_complete_incoherent_hours' => 'Las horas del cierre contradicen el historial',
    'cannot_complete_incoherent_hours_body' => 'La máquina :machine no puede cerrar el servicio con :hours :unit: :reason Corregí el horómetro o la lectura antes de cerrar.',
    'cannot_complete_no_hours_body' => 'La máquina :machine no tiene horómetro cargado y esta OT no tiene horas al abrir. Cerrarla reiniciaría el ciclo de servicio sin registrar a qué horas se hizo. Cargá las horas en el campo "Horas al abrir" o registrá una lectura de horómetro para la máquina, y volvé a intentar.',
    'service_reset_note' => 'Servicio reiniciado al completar :code',
    'alert_detail_required' => 'El detalle de la alerta es obligatorio cuando el resultado del checklist es "Alerta".',

    // Borrado bloqueado (adjuntos, checklist, repuestos): motivo mostrado en
    // el tooltip cuando el botón de eliminar está deshabilitado.
    'delete_blocked_no_permission' => 'No tienes permiso para ejecutar órdenes de trabajo.',
    'delete_blocked_closed_order' => 'Esta orden ya está cerrada. Edítala y cambia su estado para reabrirla, y así poder eliminar este registro.',
];
