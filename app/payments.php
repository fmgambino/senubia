<?php
require_once __DIR__ . "/mp_orders.php";
require_once __DIR__ . "/mp_subscriptions.php";
mp_subscription_schema();
function payment_access(array $p): bool
{
    if(($_GET["scope"]??"")==="platform")return (bool)user()["superadmin"]&&(int)$p["owner_id"]===0;
    if(user()["superadmin"]&&empty($_SESSION["tenant_id"]))return (int)$p["owner_id"]===0;
    if(!user()["superadmin"]&&($p["method"]==="mp_test"||sql("SELECT 1 FROM snb_mp_contracts WHERE payment_id=? AND environment='test'",[$p["id"]])->fetchColumn()))return false;
    if($p["purpose"]==="subscription"&&!has(["admin","accountant"]))return false;
    return (int) $p["tenant_id"] === tid() &&
        (has(["admin"]) ||
            (int) $p["payer_user_id"] === (int) user()["id"] ||
            has(["accountant"]));
}
function get_payment(int $id): array
{
    $p = sql("SELECT * FROM payments WHERE id=?", [$id])->fetch();
    if (!$p || !payment_access($p)) {
        fail("Pago no encontrado.", 404);
    }
    return $p;
}
function settle_payment(int $id, string $method, ?string $mpId = null): void
{
    db()->beginTransaction();
    try {
        $scope = sql("SELECT tenant_id,purpose FROM payments WHERE id=?",[$id])->fetch();
        if ($scope && $scope["purpose"]==="subscription") sql("SELECT id FROM tenants WHERE id=? FOR UPDATE",[$scope["tenant_id"]]);
        $p = sql("SELECT * FROM payments WHERE id=? FOR UPDATE", [
            $id,
        ])->fetch();
        if (!$p) {
            throw new RuntimeException("Pago inexistente.");
        }
        if ($p["status"] === "paid") {
            db()->commit();
            return;
        }
        if ($method==="transfer"&&($p["method"]!=="transfer"||$p["status"]!=="review"))throw new RuntimeException("La transferencia no está en revisión.");
        if ($p["purpose"] === "subscription") {
            if ($method==="transfer" && sql("SELECT 1 FROM snb_mp_contracts WHERE active_tenant=? LIMIT 1",[$p["tenant_id"]])->fetchColumn()) throw new RuntimeException("Existe un débito recurrente vigente. Cancelalo antes de aprobar una transferencia.");
            sql("SELECT id FROM tenants WHERE id=? FOR UPDATE", [
                $p["tenant_id"],
            ]);
            $snap = json_decode($p["plan_snapshot"], true);
            $count = student_count((int) $p["tenant_id"]);
            if (
                $snap["max_students"] !== null &&
                $count > (int) $snap["max_students"]
            ) {
                throw new RuntimeException(
                    "El plan comprado no cubre la matrícula activa. Requiere revisión antes de activarse.",
                );
            }
            $existing = sql("SELECT * FROM subscriptions WHERE tenant_id=?", [
                $p["tenant_id"],
            ])->fetch();
            $start = new DateTimeImmutable("today");
            if (
                $existing &&
                $existing["status"] === "active" &&
                $existing["ends_on"] >= date("Y-m-d") &&
                (int) $existing["plan_id"] === (int) $p["plan_id"]
            ) {
                $start = (new DateTimeImmutable($existing["ends_on"]))->modify(
                    "+1 day",
                );
            }
            $months=(int)$snap["months"];
            // Mantener las operaciones históricas de ciclos no estándar sin reinterpretarlas.
            $end=isset(mp_cycle_names()[$months])?new DateTimeImmutable(mp_coverage_end($start->format("Y-m-d"),$months)):$start->modify("+".$months." months")->modify("-1 day");
            $starts =
                $existing &&
                (int) $existing["plan_id"] === (int) $p["plan_id"] &&
                $existing["status"] === "active" &&
                $existing["ends_on"] >= date("Y-m-d")
                    ? $existing["starts_on"]
                    : $start->format("Y-m-d");
            sql(
                "INSERT INTO subscriptions(tenant_id,plan_id,starts_on,ends_on,status) VALUES(?,?,?,?,'active') ON DUPLICATE KEY UPDATE plan_id=VALUES(plan_id),starts_on=VALUES(starts_on),ends_on=VALUES(ends_on),status='active'",
                [
                    $p["tenant_id"],
                    $p["plan_id"],
                    $starts,
                    $end->format("Y-m-d"),
                ],
            );
        } else {
            $fee = sql(
                "SELECT id FROM resources WHERE id=? AND tenant_id=? AND kind='fee' FOR UPDATE",
                [$p["resource_id"], $p["tenant_id"]],
            )->fetch();
            if (!$fee) {
                throw new RuntimeException("Cuota inexistente.");
            }
            if (
                sql(
                    "SELECT id FROM payments WHERE tenant_id=? AND resource_id=? AND purpose='fee' AND status='paid' AND id<>?",
                    [$p["tenant_id"], $p["resource_id"], $id],
                )->fetch()
            ) {
                throw new RuntimeException(
                    "Esta cuota ya tiene un pago aprobado; revisar posible pago duplicado.",
                );
            }
        }
        sql(
            "UPDATE payments SET status='paid',method=?,mp_payment_id=?,paid_at=NOW() WHERE id=?",
            [$method, $mpId, $id],
        );
        sql(
            "INSERT INTO audit(tenant_id,user_id,action,detail) VALUES(?,?,?,?)",
            [
                $p["tenant_id"],
                $p["payer_user_id"],
                "payment.confirmed",
                json(["payment_id" => $id, "method" => $method]),
            ],
        );
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        throw $e;
    }
}
function reconcile_mp(array $p, string $mpId): array
{
    if (!preg_match('/^\d{1,30}$/', $mpId)) {
        fail("Identificador de pago inválido.");
    }
    $s = sql("SELECT * FROM payment_settings WHERE owner_id=?", [
        $p["owner_id"],
    ])->fetch();
    if (!$s || !$s["mp_enabled"]) {
        fail("Mercado Pago no está habilitado.");
    }
    $pay = api_mp("GET", "/v1/payments/" . $mpId, unseal($s["mp_token"]));
    if (
        ($pay["external_reference"] ?? "") !== $p["reference"] ||
        ($pay["currency_id"] ?? "") !== $p["currency"] ||
        (int) round((float) ($pay["transaction_amount"] ?? 0) * 100) !==
            (int) round((float) $p["amount"] * 100)
    ) {
        throw new RuntimeException(
            "El pago no coincide con la operación esperada.",
        );
    }
    if (($pay["status"] ?? "") === "approved") {
        settle_payment((int) $p["id"], "mercadopago", $mpId);
    }
    return ["status" => $pay["status"] ?? "unknown"];
}
