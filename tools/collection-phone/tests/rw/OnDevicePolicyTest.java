package com.exotic.paymentcapture.tests;

import android.app.Activity;
import android.app.Instrumentation;
import android.content.pm.ApplicationInfo;
import android.content.pm.PackageInfo;
import android.content.pm.PackageManager;
import android.os.Bundle;
import java.lang.reflect.Method;
import java.util.Arrays;

/** Rwanda build: exercises the installed release APK's filter without reading or injecting any SMS. */
public final class OnDevicePolicyTest extends Instrumentation {
    private int checks;
    private Method classify;

    @Override public void onCreate(Bundle arguments) { super.onCreate(arguments); start(); }
    private void expect(String sender, String text, String expected) throws Exception {
        String actual = classify.invoke(null, sender, text).toString();
        if (!actual.equals(expected)) throw new AssertionError("Synthetic installed-filter case " + checks + " failed");
        checks++;
    }
    @Override public void onStart() {
        Bundle result = new Bundle();
        try {
            Class<?> policy = getTargetContext().getClassLoader().loadClass("me.capcom.smsgateway.modules.receiver.PaymentOnlyPolicy");
            classify = policy.getMethod("classify", String.class, String.class);
            String[] financial = {
                "You have received 10000 RWF from Fixture PAYER (*********912) at 2026-12-02 10:13:17. Balance: 21890 RWF. FT Id: 32000000001. ET Id: -.",
                "You have received 12000 RWF from Fixture PAYER (*********944) at 2026-12-02 10:09:27. Balance: 11940 RWF. Fee 60 RWF. FT Id: 32000000002. ET Id: -.",
                "You have received 9000 RWF from Fixture PAYER (*********481) at 2026-11-23 08:31:48. Message from sender: fixture note. Balance:2034536 RWF. FT Id: 32000000003.",
                "*161*TxId:23000000004*R*You have received 35000 RWF from Fixture PAYER (*********641) on your mobile money account at 2025-10-01 15:20:14. Message from sender: .Your new balance:58705 RWF.Thank you for using MTN MobileMoney.",
                "You have received 7000 RWF from Fixture PAYER (*********864) ) on your mobile money account at 2024-06-11 13:25:41. Message from sender: . Your new balance:3139475 RWF. Financial Transaction Id: 14000000005.",
                "*143*R*The transaction from FIXTURE (250780000004) with 5000 RWF has been reversed at 2026-09-18 09:38:18. Your new balance is 1433895 RWF. .Thank you for using MTN MobileMoney.*EN#",
                "A reversal has been initiated for the transaction from FIXTURE (250780000005) with 28750 RWF. The amount will be reversed within 3 days.",
            };
            for (String text : financial) {
                expect("M-Money", text, "FINANCIAL");
                expect("MoMo", text, "REJECT");
                expect("M-Money ", text, "REJECT");
                expect("M-Money", text + " Your OTP is 123456", "REJECT");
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
            for (String text : other) expect("M-Money", text, "REJECT");
            expect("M-Money", "You have received 5000 RWF in a changed layout without an ID", "DRIFT");
            expect("M-Money", "*161*TxId:1*R*You have received 5000 RWF in a changed layout", "DRIFT");
            expect("M-Money", "Your transfer has been reversed in a new wording", "DRIFT");
            expect("M-Money", null, "REJECT");
            expect("M-PESA", financial[0], "REJECT");
            PackageInfo info = getTargetContext().getPackageManager().getPackageInfo(getTargetContext().getPackageName(), PackageManager.GET_PERMISSIONS);
            if (Arrays.asList(info.requestedPermissions).contains("android.permission.SEND_SMS")) throw new AssertionError("Release requested outgoing SMS permission");
            if ((info.applicationInfo.flags & ApplicationInfo.FLAG_DEBUGGABLE) != 0) throw new AssertionError("Candidate must be a release build");
            result.putString("result", checks + " installed release filter cases passed; outgoing SMS permission absent; release is not debuggable");
            finish(Activity.RESULT_OK, result);
        } catch (Throwable error) {
            result.putString("result", "Installed bridge acceptance failed: " + error.getClass().getSimpleName());
            finish(Activity.RESULT_CANCELED, result);
        }
    }
}
