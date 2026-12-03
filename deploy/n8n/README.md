# n8n workflow: ပုံ → 1688 ပစ္စည်း → ERP

ဖိုင်: `photo-to-1688-matches.json`

Telegram bot ကို ပစ္စည်းပုံ ပို့လိုက်ရင် ဒီ workflow က အောက်ပါအတိုင်း လုပ်ပေးတယ်:

1. Gemini က ပုံကိုကြည့်ပြီး တရုတ်ရှာဖွေစကားလုံးတွေ ထုတ်ပေးတယ်။
2. Apify actor က အဲဒီစကားလုံးနဲ့ 1688 မှာ ရှာတယ်။
3. ထိပ်ဆုံးရလဒ်တွေကို ERP (`POST /api/sourcing/offers`) ဆီ ပို့တယ်။ ERP က size/color နဲ့ ဈေးကို ဖတ်ပြီး "1688 matches" ထဲ သိမ်းထားမယ်။
4. Telegram မှာ အဖြေ ပြန်ပို့ပေးတယ်။

> ⚠️ **TEST bot ကိုပဲ သုံးပါ။** Live bot (@cactus_shop_management_bot) ကို မချိတ်ပါနဲ့။

## Import လုပ်နည်း

1. n8n → **Workflows → Import from File** → `photo-to-1688-matches.json` ကို ရွေးပါ။
2. **Config** node ကိုဖွင့်ပြီး ဖြည့်ပါ:
   - `app_url` — ERP လိပ်စာ (ဥပမာ `https://erp.1-2-3-4.sslip.io`)
   - `apify_actor` — Apify ပေါ်က 1688 search actor ရဲ့ ID (ဥပမာ `username~actor-name`)
   - `max_results` — ERP ထဲ ထည့်မယ့် ရလဒ်အရေအတွက် (မူလ 3)
3. အောက်က credential ၄ ခုကို ဖန်တီးပြီး node တစ်ခုချင်းစီမှာ ရွေးပေးပါ။
4. Test bot ကို ပုံတစ်ပုံ ပို့ပြီး စမ်းပါ။ အလုပ်လုပ်ရင် **Publish / Active** လုပ်ပါ။

## ဖန်တီးရမယ့် Credentials

| Credential | အမျိုးအစား | ဖြည့်ရမှာ |
| --- | --- | --- |
| Telegram – TEST bot | Telegram API | @BotFather ကပေးတဲ့ **test bot** ရဲ့ token |
| Gemini API key | Header Auth | Name: `x-goog-api-key` · Value: Google AI Studio API key (free) |
| Apify token | Query Auth | Name: `token` · Value: Apify → Settings → API token |
| Cactus ERP sourcing token | Header Auth | Name: `Authorization` · Value: `Bearer ` + ERP `.env` ထဲက `SOURCING_API_TOKEN` |

`SOURCING_API_TOKEN` ကို ဒီလိုထုတ်ပါ: `openssl rand -hex 32`။ ERP `.env` (သို့) `.env.production` ထဲမှာ ထည့်ပြီး app ကို restart လုပ်ပါ။

## သတိထားရန်

- Apify actor တွေက ရလဒ်ပုံစံ မတူကြဘူး။ "Top matches" node က `url / offerUrl / detailUrl / offerId` ကို ရှာပြီး မူရင်း JSON တစ်ခုလုံးကို ERP ဆီ ပို့တယ်။ Actor က `skuProps` ပါတဲ့ အသေးစိတ်ကို ပြန်ပေးရင် ERP က size/color ကို ချက်ချင်းဖတ်နိုင်တယ်။ Link ပဲပါရင် ERP က page ကို ကိုယ်တိုင်ဖတ်ဖို့ ကြိုးစားမယ်။
- 1688 က login / စစ်ဆေးမှု တောင်းရင် ERP က ကျော်ဖို့ မကြိုးစားဘူး။ အဲဒီအခါ ERP → 1688 matches → "Find variants" မှာ page source ကို paste လုပ်ပါ။
- Apify free plan မှာ လစဉ် credit အကန့်အသတ် ရှိတယ်။ `max_results` ကို နည်းနည်းပဲ ထားပါ။
