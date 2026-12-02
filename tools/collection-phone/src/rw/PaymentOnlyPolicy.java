package me.capcom.smsgateway.modules.receiver;

import java.util.regex.Pattern;

/**
 * Rwanda MTN MoMo wallet build: reject nonfinancial content before it reaches the bridge's logs, inbox or outbox.
 * Only incoming wallet credits (FT Id / TxId / Financial Transaction Id layouts) and reversal notices leave the
 * phone; transfers out, statements, promotions and account notices stay on the device (2 Dec 2026).
 */
public final class PaymentOnlyPolicy {
    public static final String VERSION = "exotic-rw-v1";
    public enum Decision { REJECT, FINANCIAL, DRIFT }
    private static final String SENDER = "M-Money";
    private static final Pattern SECRET = Pattern.compile(
        "(?i)\\b(?:OTP|PIN|password|passcode|verification|authentication|one[ -]time|secret code)\\b");
    private static final Pattern USSD = Pattern.compile("^\\*\\d+\\*(?:TxId:\\d+\\*)?[A-Z]\\*");
    private static final Pattern TRANSACTION = Pattern.compile("(?i)(?:FT Id|TxId|Financial Transaction Id):\\s*\\d{9,13}\\b");
    private static final Pattern CREDIT = Pattern.compile("(?i)^You have received [0-9]");
    private static final Pattern REVERSED = Pattern.compile("(?i)^The transaction from .+? \\(\\+?\\d{9,12}\\) with [0-9]+ RWF has been reversed\\b");
    private static final Pattern INITIATED = Pattern.compile("(?i)^A reversal has been initiated for the transaction from .+? \\(\\+?\\d{9,12}\\) with [0-9]+ RWF\\b");
    private static final Pattern REVERSAL = Pattern.compile("(?i)revers|withheld");
    private static final Pattern OUTGOING = Pattern.compile(
        "(?i)^(?:[0-9]+ RWF transferred to|You have (?:sent|bought|paid|withdrawn|transferred)|Your payment of|Your account \\(FRI:|Hello, you have successfully changed)|\\bPAYMENT RWF [0-9]+ Receiver:");

    private PaymentOnlyPolicy() {}

    public static Decision classify(String sender, String body) {
        if (!SENDER.equals(sender) || body == null || body.length() > 16000 || SECRET.matcher(body).find()) {
            return Decision.REJECT;
        }
        String plain = USSD.matcher(body).replaceFirst("");
        if (OUTGOING.matcher(plain).find()) return Decision.REJECT;
        // Reversal notices are retained for staff even when the credit template changes.
        if (REVERSED.matcher(plain).find() || INITIATED.matcher(plain).find()) return Decision.FINANCIAL;
        if (REVERSAL.matcher(plain).find()) return Decision.DRIFT;
        if (CREDIT.matcher(plain).find()) {
            // Unfamiliar credit layouts reach CRM quarantine; never silently drop a new template.
            return plain.contains(" RWF ") && TRANSACTION.matcher(body).find() ? Decision.FINANCIAL : Decision.DRIFT;
        }
        return Decision.REJECT;
    }
}
