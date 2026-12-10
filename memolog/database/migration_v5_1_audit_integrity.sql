-- MEMOLOG v5.1: enforce audit-trail immutability at the database level.
-- Idempotent. Blocks UPDATE on event logs and receipts (except receipt confirmation
-- fields) and blocks direct DELETE (cascading deletes from a removed parent are allowed).

CREATE OR REPLACE FUNCTION memolog_block_event_change() RETURNS trigger AS $$
BEGIN
    IF TG_OP = 'UPDATE' THEN
        RAISE EXCEPTION '% is append-only: UPDATE is not allowed', TG_TABLE_NAME USING ERRCODE = 'integrity_constraint_violation';
    END IF;
    -- DELETE: allowed only when the parent row is already gone (ON DELETE CASCADE)
    IF TG_TABLE_NAME = 'delivery_events' THEN
        IF EXISTS (SELECT 1 FROM deliveries WHERE delivery_id = OLD.delivery_id) THEN
            RAISE EXCEPTION 'delivery_events is append-only: DELETE is not allowed' USING ERRCODE = 'integrity_constraint_violation';
        END IF;
    ELSIF TG_TABLE_NAME = 'order_events' THEN
        IF EXISTS (SELECT 1 FROM customer_orders WHERE order_id = OLD.order_id) THEN
            RAISE EXCEPTION 'order_events is append-only: DELETE is not allowed' USING ERRCODE = 'integrity_constraint_violation';
        END IF;
    END IF;
    RETURN OLD;
END;
$$ LANGUAGE plpgsql;

CREATE OR REPLACE FUNCTION memolog_protect_receipt() RETURNS trigger AS $$
BEGIN
    IF TG_OP = 'UPDATE' THEN
        -- supersedes_receipt_id may only be nulled (FK ON DELETE SET NULL cascade)
        IF (to_jsonb(NEW) - 'confirmed_by' - 'confirmed_at' - 'supersedes_receipt_id')
           IS DISTINCT FROM (to_jsonb(OLD) - 'confirmed_by' - 'confirmed_at' - 'supersedes_receipt_id')
           OR (NEW.supersedes_receipt_id IS DISTINCT FROM OLD.supersedes_receipt_id AND NEW.supersedes_receipt_id IS NOT NULL) THEN
            RAISE EXCEPTION 'order_receipts are immutable snapshots; issue a corrected version instead' USING ERRCODE = 'integrity_constraint_violation';
        END IF;
        RETURN NEW;
    END IF;
    IF EXISTS (SELECT 1 FROM customer_orders WHERE order_id = OLD.order_id) THEN
        RAISE EXCEPTION 'order_receipts are immutable snapshots: DELETE is not allowed' USING ERRCODE = 'integrity_constraint_violation';
    END IF;
    RETURN OLD;
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS trg_delivery_events_append_only ON delivery_events;
CREATE TRIGGER trg_delivery_events_append_only BEFORE UPDATE OR DELETE ON delivery_events
    FOR EACH ROW EXECUTE FUNCTION memolog_block_event_change();

DROP TRIGGER IF EXISTS trg_order_events_append_only ON order_events;
CREATE TRIGGER trg_order_events_append_only BEFORE UPDATE OR DELETE ON order_events
    FOR EACH ROW EXECUTE FUNCTION memolog_block_event_change();

DROP TRIGGER IF EXISTS trg_order_receipts_immutable ON order_receipts;
CREATE TRIGGER trg_order_receipts_immutable BEFORE UPDATE OR DELETE ON order_receipts
    FOR EACH ROW EXECUTE FUNCTION memolog_protect_receipt();
