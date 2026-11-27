<?php

return [
    'alerts' => 'Alertas',
    'alert' => 'Alerta',
    'type' => 'Tipo',
    'title' => 'Título',
    'message' => 'Mensaje',
    'status' => 'Estado',
    'notified_at' => 'Notificada',
    'created_at' => 'Creada',
    'acknowledge' => 'Reconocer',
    'resolve' => 'Resolver',
    'empty_heading' => 'Sin alertas',
    'empty_desc' => 'Aquí aparecerán las alertas de servicio, checklist y horómetro.',

    'status_open' => 'Abierta',
    'status_acknowledged' => 'Reconocida',
    'status_resolved' => 'Resuelta',

    'type_service' => 'Servicio',
    'type_checklist' => 'Checklist',
    'type_hourmeter' => 'Horómetro',
    'type_other' => 'Otro',

    'auto_title' => 'Próximo a servicio: :machine',
    'auto_message' => 'La máquina :machine tiene :hours h restantes para su próximo servicio programado.',
    'auto_message_miles' => 'La máquina :machine tiene :hours mi restantes para su próximo servicio programado.',

    'checklist_title' => 'Alerta de checklist: :machine (:code)',

    'create_work_order' => 'Crear orden de trabajo',
    'create_work_order_confirm' => 'Esto abrirá una nueva orden de trabajo preventiva para esta máquina y marcará la alerta como reconocida.',

    'mail_subject' => 'Flota: :count máquina(s) por revisar para servicio',
    'mail_subject_urgent' => 'Flota: :urgent FUERA DE TOLERANCIA — :count máquina(s) por revisar',
    'mail_heading' => 'Estado de servicio de la flota',
    'mail_intro' => 'Foto de hoy (:date): :count máquina(s) próximas o vencidas para su servicio programado.',
    'mail_section_upcoming' => 'Próximas a mantenimiento',
    'mail_section_upcoming_help' => 'Todavía les quedan horas (o millas), pero ya están dentro de su aviso anticipado.',
    'mail_section_overdue_tolerated' => 'Vencidas dentro de tolerancia',
    'mail_section_overdue_tolerated_help' => 'Ya pasaron su servicio, pero siguen dentro del margen que se tolera.',
    'mail_section_overdue_urgent' => 'Fuera de tolerancia — urgente',
    'mail_section_overdue_urgent_help' => 'Pasaron su servicio más allá del margen tolerado. Requieren atención ya.',
    'mail_col_machine' => 'Tipo / marca / modelo',
    'mail_col_remaining' => 'Restantes',
    'mail_col_last_reading' => 'Última lectura',
    'mail_cta' => 'Abrir el panel de flota',
];
