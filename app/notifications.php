<?php
// Avisos de administración: detalle mínimo, sin datos de documentos ni credenciales.
function notify_superadmins(string $event,int $actor,int $tenant): void {
    $labels=['auth.login'=>'Inicio de sesión','auth.logout'=>'Cierre de sesión','user.saved'=>'Usuario actualizado','user.linked'=>'Cuenta vinculada','membership.status'=>'Acceso institucional actualizado','resource.saved'=>'Datos institucionales actualizados','resource.deleted'=>'Dato institucional eliminado','update.installed'=>'Actualización instalada','update.rollback'=>'Actualización revertida'];
    if(!isset($labels[$event]))return;
    $name=(string)sql('SELECT name FROM users WHERE id=?',[$actor])->fetchColumn();
    $scope=$tenant?(string)sql('SELECT name FROM tenants WHERE id=?',[$tenant])->fetchColumn():'SENUBIA';
    foreach(sql('SELECT id FROM users WHERE superadmin=1 AND active=1')->fetchAll() as $admin)sql('INSERT INTO snb_notifications(tenant_id,recipient_id,created_by,title,body) VALUES(0,?,?,?,?)',[$admin['id'],$actor,$labels[$event],$name.' · '.$scope.'. Consultá Auditoría para revisar el evento.']);
}
