import me.capcom.smsgateway.modules.receiver.PaymentOnlyPolicy;

/** Synthetic Rwanda MTN MoMo wallet cases only; no private SMS. */
public final class PaymentOnlyPolicyTest {
    private static int checks;
    private static void expect(String sender, String message, PaymentOnlyPolicy.Decision decision) {
        if (PaymentOnlyPolicy.classify(sender, message) != decision) throw new AssertionError("Synthetic Rwanda filter case " + checks + " failed");
        checks++;
    }
    public static void main(String[] args) {
        String[] financial = {
            "You have received 10000 RWF from Fixture PAYER (*********912) at 2026-12-02 10:13:17. Balance: 21890 RWF. FT Id: 32000000001. ET Id: -.",
            "You have received 12000 RWF from Fixture PAYER (*********944) at 2026-12-02 10:09:27. Balance: 11940 RWF. Fee 60 RWF. FT Id: 32000000002. ET Id: -.",
            "You have received 9000 RWF from Fixture PAYER (*********481) at 2026-11-23 08:31:48. Message from sender: fixture note. Balance:2034536 RWF. FT Id: 32000000003.",
            "*161*TxId:23000000004*R*You have received 35000 RWF from Fixture PAYER (*********641) on your mobile money account at 2025-10-01 15:20:14. Message from sender: .Your new balance:58705 RWF.Thank you for using MTN MobileMoney.",
            "You have received 7000 RWF from Fixture PAYER (*********864) ) on your mobile money account at 2024-06-11 13:25:41. Message from sender: . Your new balance:3139475 RWF. Financial Transaction Id: 14000000005.",
            "*143*R*The transaction from FIXTURE (250780000004) with 5000 RWF has been reversed at 2026-09-18 09:38:18. Your new balance is 1433895 RWF. .Thank you for using MTN MobileMoney.*EN#",
            "A reversal has been initiated for the transaction from FIXTURE (250780000005) with 28750 RWF. The amount will be reversed within 3 days.",
        };
        for (String body : financial) {
            expect("M-Money", body, PaymentOnlyPolicy.Decision.FINANCIAL);
            expect("MoMo", body, PaymentOnlyPolicy.Decision.REJECT);
            expect("M-Money ", body, PaymentOnlyPolicy.Decision.REJECT);
            expect("M-Money", body + " Your OTP is 123456", PaymentOnlyPolicy.Decision.REJECT);
        }
        String[] other = {
            "*165*S*10000 RWF transferred to FIXTURE (250780000006) from 31486052 at 2024-07-03 14:51:03 .Fee was: 100 RWF. New balance: 3129375 RWF.*EN#",
            "Your account (FRI:250780000007/MM) has been set to passive state due to inactivity",
            "Your account (FRI:250780000007/MM) has been reactivated.",
            "Hello, you have successfully changed your user profile from: MTNR Mobile Money Subscriber to another",
            "1) 2025-03-05 PAYMENT RWF 24000 Receiver: 36000000 Sender: 250780000008 Fee: RWF \n2) 2025-03-05 PAYMENT RWF 9000 Receiver: 36000000 Sender: 250780000009 Fee: RWF",
            "Your MoMo PIN reset code is 1234",
            "Ntucikwe! Ishyura ukoresheje MoMo urahabwa 5% y'amafaranga.",
        };
        for (String body : other) expect("M-Money", body, PaymentOnlyPolicy.Decision.REJECT);
        expect("M-Money", "You have received 5000 RWF in a changed layout without an ID", PaymentOnlyPolicy.Decision.DRIFT);
        expect("M-Money", "*161*TxId:1*R*You have received 5000 RWF in a changed layout", PaymentOnlyPolicy.Decision.DRIFT);
        expect("M-Money", "Your transfer has been reversed in a new wording", PaymentOnlyPolicy.Decision.DRIFT);
        expect("M-Money", null, PaymentOnlyPolicy.Decision.REJECT);
        expect("M-PESA", financial[0], PaymentOnlyPolicy.Decision.REJECT);
        System.out.println(checks + " synthetic Rwanda filter checks passed; no private SMS used.");
    }
}
