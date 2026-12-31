# Wise payouts to affiliates and Argo accountants: sources

Wise Help Centre pages behind the Wise payout choice in `community/affiliate/payout_methods.php`. Every page was read on 2026-12-31. The text copies are in `C:\Users\evand\Desktop\Tax sources\Payment provider sources\Wise\`, not in git. Copy this manifest there again when you change it.

| File | Title | URL |
|---|---|---|
| wise-send-to-an-email-address.txt | How can I send money to an email address? | https://wise.com/help/articles/2932105/how-can-i-send-money-to-an-email-address |
| wise-adding-a-recipient.txt | Adding a recipient | https://wise.com/help/articles/0wHDD4rMzUA9hcbq0nZoj/adding-a-recipient |
| wise-currencies-you-can-send.txt | What currencies can I send to and from? | https://wise.com/help/articles/2571907/what-currencies-can-i-send-to-and-from |
| wise-guide-lkr.txt | Guide to LKR transfers | https://wise.com/help/articles/2955300/guide-to-lkr-transfers |
| wise-guide-uah.txt | Guide to UAH transfers | https://wise.com/help/articles/2932349/guide-to-uah-transfers |
| wise-guide-ghs.txt | Guide to GHS transfers | https://wise.com/help/articles/2949655/guide-to-ghs-transfers |
| wise-guide-bdt.txt | Guide to BDT transfers | https://wise.com/help/articles/2932161/guide-to-bdt-transfers |
| wise-guide-usd.txt | Guide to USD transfers | https://wise.com/help/articles/2932150/guide-to-usd-transfers |

What the payout choice relies on:

- Sending to an email address: Wise emails the recipient and asks for their bank details once it has the money. Someone without a Wise account must open one with the same email address to claim it. They have 10 days, after which Wise cancels the transfer and refunds the sender. Pay by email is on the Wise website only.
- Pay by email does not work when sending to LKR, BDT, COP, CNY, UAH, BWP, GHS or USD by Global Swift, or to Swift account details. The limits on sending from BRL or INR do not touch payouts sent from CAD.
- A recipient who already has Wise can be found by Wisetag, email address or phone number, with no bank details needed.
- The currencies offered are the ones Wise sends to. Left out: BDT ("You can't send business transfers to BDT"), COP and PKR ("unable to send business payments"), and CNY ("from a limited list of countries").
- Paid with details instead of email, using what each guide says Wise needs:
  - LKR: full name, bank and branch, and an account number of 6 to 15 digits.
  - UAH: the recipient's name, last name first, and an IBAN for a bank account in Ukraine, plus their address.
  - GHS: a mobile number for an MTN, Airtel-Tigo or Telecel wallet. Transfers to bank accounts in Ghana are paused.
- USD by email reaches a Wise account or a bank in the US, since the Global Swift route to banks outside the US is excluded from pay by email.

Not relied on: Wise's API. Payouts are sent by hand in Wise, so the site never calls it.
