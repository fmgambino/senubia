<?php
// Controlador users; incluido únicamente por public/api.php.
function account_roles(mixed $value): array
{
    if(!is_array($value)||!$value||count($value)>count(ROLES))fail("Seleccioná roles válidos.");
    foreach($value as $role)if(!is_string($role)||!isset(ROLES[$role]))fail("Rol inválido.");
    return array_values(array_unique($value));
}
if ($action === "users") {
    $tenant=tid();
    if ($method === "GET") {
        if (has(["admin", "hr", "accountant", "secretary", "director"])) {
            $rows=sql("SELECT u.id,u.name,u.email,u.active,m.roles FROM memberships m JOIN users u ON u.id=m.user_id WHERE m.tenant_id=? ORDER BY u.name",[$tenant])->fetchAll();
            foreach($rows as &$row)$row['membership_status']=setting('membership:'.$tenant.':'.$row['id'])['status']??'active';
            reply($rows);
        }
        reply(sql("SELECT u.id,u.name FROM memberships m JOIN users u ON u.id=m.user_id WHERE m.tenant_id=? AND u.id=?",[$tenant,user()["id"]])->fetchAll());
    }
    permit(["admin"]);
    $b=input();
    $name=is_string($b["name"]??null)?trim($b["name"]):"";
    $email=is_string($b["email"]??null)?strtolower(trim($b["email"])):"";
    $r=account_roles($b["roles"]??null);
    $password=$b["password"]??"";
    if($name===""||strlen($name)>160||strlen($email)>190||!filter_var($email,FILTER_VALIDATE_EMAIL))fail("Revisá nombre y correo.");
    if(!is_string($password)||($password!==""&&!valid_new_password($password)))fail("Usá entre 12 y 72 bytes de contraseña.");
    $id=(int)($b["id"]??0);
    if($id<0)fail("Usuario no válido.");
    if(!$id&&!valid_new_password($password))fail("Usá entre 12 y 72 bytes de contraseña.");
    $actor=user();$epoch=null;
    db()->beginTransaction();
    try {
        if($id){
            // Always bind authorization to the selected institution; lock target account and membership.
            $existing=sql("SELECT u.id,u.superadmin FROM users u JOIN memberships m ON m.user_id=u.id WHERE m.tenant_id=? AND u.id=? FOR UPDATE",[$tenant,$id])->fetch();
            if(!$existing){db()->rollBack();fail("Usuario no encontrado.",404);}
            if($existing["superadmin"]){db()->rollBack();fail("El SuperAdmin se administra desde su propia cuenta.",403);}
            if($id===(int)$actor["id"]&&!in_array("admin",$r,true)){db()->rollBack();fail("No podés quitarte tu propio acceso administrativo.",403);}
            if($password!==""){
                $otherMemberships=sql("SELECT tenant_id FROM memberships WHERE user_id=? FOR UPDATE",[$id])->fetchAll();
                if(count($otherMemberships)>1&&!$actor["superadmin"]){db()->rollBack();fail("La contraseña de una cuenta compartida debe cambiarla su titular.",403);}
            }
            sql("UPDATE memberships SET roles=? WHERE tenant_id=? AND user_id=?",[json($r),$tenant,$id]);
            if($password!==""){
                sql("UPDATE users SET password_hash=? WHERE id=?",[password_hash($password,PASSWORD_DEFAULT),$id]);
                $epoch=bin2hex(random_bytes(16));
            }
        }else{
            if(sql("SELECT id FROM users WHERE email=?",[$email])->fetch()){
                db()->rollBack();fail("Ese correo ya existe. El SuperAdmin puede vincular la cuenta existente desde el procedimiento documentado.",409);
            }
            sql("INSERT INTO users(name,email,password_hash) VALUES(?,?,?)",[$name,$email,password_hash($password,PASSWORD_DEFAULT)]);
            $id=(int)db()->lastInsertId();
            sql("INSERT INTO memberships(tenant_id,user_id,roles) VALUES(?,?,?)",[$tenant,$id,json($r)]);
        }
        audit("user.saved",["id"=>$id,"roles"=>$r,"password_changed"=>$epoch!==null]);
        if($epoch!==null)put_setting("session-revoked:".$id,["at"=>time(),"epoch"=>$epoch]);
        db()->commit();
    }catch(Throwable $e){
        if(db()->inTransaction())db()->rollBack();
        // A concurrent duplicate of an otherwise valid address is a conflict, not an unsafe SQL message.
        if($e instanceof PDOException&&$e->getCode()==="23000")fail("La cuenta o membresía ya existe.",409);
        throw $e;
    }
    if($epoch!==null&&$id===(int)$actor["id"]){session_regenerate_id(true);$_SESSION["auth_epoch"]=$epoch;}
    reply(["id"=>$id]);
}
if ($action === "link_user" && $method === "POST") {
    super();
    $tenant=tid();
    $b=input();
    $email=is_string($b["email"]??null)?strtolower(trim($b["email"])):"";
    if(strlen($email)>190||!filter_var($email,FILTER_VALIDATE_EMAIL))fail("Correo inválido.");
    $r=account_roles($b["roles"]??null);
    db()->beginTransaction();
    try{
        // Serialize with institutional password resets before adding shared membership.
        $id=sql("SELECT id FROM users WHERE email=? FOR UPDATE",[$email])->fetchColumn();
        if(!$id){db()->rollBack();fail("Usuario no encontrado.",404);}
        sql("INSERT INTO memberships(tenant_id,user_id,roles) VALUES(?,?,?) ON DUPLICATE KEY UPDATE roles=VALUES(roles)",[$tenant,$id,json($r)]);
        audit("user.linked",["id"=>$id]);
        db()->commit();
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
    reply(["ok"=>true]);
}
