# What is true about Argo Books

This is the list of things that may be said about Argo Books in a post or an email. If a claim is not here and not on the live site, it is not said. Each line gives where it comes from, so it can be checked again when the app changes.

Prices and monthly limits are not in this file, because they are set on the server and change. They arrive at the start of every run as `plans_and_prices`. Use those figures and no others.

When a line here and the live site disagree, do not use either. Say so in your summary, so the owner can fix whichever is wrong.

## What it is

1. Argo Books is accounting and bookkeeping software for small businesses. (Home page title.)
2. It is a desktop app, not a cloud service. (Feature pages: "a desktop application, not a cloud service".)
3. It is made for people with no accounting training. There are no debits and credits to learn. (Expense and revenue page.)
4. It is free to download and use, with two paid plans: Premium, and Premium with payroll, which is everything in Premium plus payroll. (Pricing page.)

## Who makes it

5. Argo Books is built and supported in Saskatoon, Canada. (About page.)
6. It was started in 2024 by Evan, its founder, who built it. (About page.)
7. Support questions are answered by the person who built it. (About page: "When you write in, you hear from the person who built it".)

## Where it runs and how to get it

8. It runs on Windows, macOS and Linux. (Downloads page.)
9. On Windows it needs Windows 10 or later, and it is also in the Microsoft Store. (Downloads page.)
10. On Mac it needs macOS 14 Sonoma or later, and there are versions for both Apple Silicon and Intel Macs. It can also be installed with Homebrew. (Downloads page, What's New.)
11. On Linux it comes as an AppImage, which runs on Ubuntu, Debian, Fedora and others with nothing else to install. (Downloads page.)
12. It is available in 54 languages, and a new install opens in the computer's own language when that translation exists. (Site: "54 languages supported". What's New.)
13. It works in 59 currencies. (Pricing page.)
14. It labels tax with the term each country uses, such as GST/HST in Canada, VAT in the UK and EU, and Sales Tax in the US. (Report builder page.)

## The free plan

15. No credit card, no trial period and no account are needed to start. (Pricing page, invoicing page.)
16. Products, customers and transactions have no cap. (Pricing page.)
17. Sending invoices, scanning receipts, importing spreadsheets and importing bank statements with AI each have a monthly limit. The limits are in `plans_and_prices`. (`config/plans.json`.)
18. Quotes are unlimited on every plan. (Quotes page.)
19. Inventory, including multiple locations, low-stock alerts and purchase orders, is on the free plan. (Inventory page.)
20. Rental management is on the free plan. (Rental page.)
21. The whole report builder, with every accounting statement, is on the free plan with no usage limit. (Report builder page.)
22. Online payment links, so a customer can pay an invoice by card through the business's own Stripe or Square account, are on every plan. (Pricing page, `config/plans.json`.)

## Premium

23. Unlimited invoices. (`config/plans.json`.)
24. Higher monthly limits for receipt scans, spreadsheet imports and bank statement imports. The limits are in `plans_and_prices`. (`config/plans.json`.)
25. Payroll for Canada, the US, India, Ireland, Singapore and South Africa is not on Premium. It is on Premium with payroll, which includes everything in Premium. (Pricing page, `config/plans.json`.)
26. Revenue forecasting. (`config/plans.json`.)
27. Signing in with Windows Hello, Touch ID, or the Linux login. (Pricing page.)
28. The API. (`config/plans.json`.)
29. Priority support. (`config/plans.json`.)
30. It is billed monthly or yearly, in Canadian dollars, plus any sales tax that applies. Payment is by card through Stripe. The prices are in `plans_and_prices`: `premium_monthly_price` and `premium_yearly_price` for Premium, and `premium_payroll_monthly_price` and `premium_payroll_yearly_price` for Premium with payroll. (Pricing page, Terms of Service.)
31. It can be cancelled at any time from the customer's account, and stays active until the end of the period already paid for. (Pricing page.)

## Your data

32. The company file is kept on the user's own computer. It can be backed up or moved like any other file. (Home page, feature pages.)
33. The everyday bookkeeping works without an internet connection. (Home page.)
34. The company's data is encrypted with AES-256-GCM before it is saved. (Documentation, encryption page.)
35. Importing a bank statement needs no bank login and no connection to the bank. It works from the file the user exports. (Bank statement import page.)
36. Scanning a receipt needs an internet connection, because reading it is done by a call to an AI service. The receipt image and the expense it creates are stored on the user's computer. (Receipt scanning page.)
37. Argo Books can keep automatic dated backups of a company: after every save, once a day or once a week, and before an import. (What's New.)

## What it does

### Invoices and quotes

38. An invoice can be built from saved customers and items, with totals and tax worked out. (Invoicing page.)
39. Invoices have templates, and the template and accent colour can be changed. (Invoicing page.)
40. Each invoice has a status: draft, sent, viewed, paid, overdue. (Invoicing page.)
41. A paid invoice becomes revenue in the books without a second entry. (Invoicing page.)
42. Invoices can repeat on a schedule. (What's New: recurring invoices.)
43. A quote is sent as a link where the customer can accept or decline it online, with nothing to install or sign up for. (Quotes page.)
44. An accepted quote turns into a draft invoice in one click. (Quotes page.)
45. A quote does not count as income until it becomes an invoice. (Quotes page.)

### Money in and out

46. An expense or a sale is recorded with a guided form that checks it before saving. (Expense and revenue page.)
47. Monthly revenue, expenses and net profit update as entries are saved. (Expense and revenue page.)
48. Every change is kept, with history and undo. (Expense and revenue page.)
49. An expense, sale or invoice can be duplicated. (What's New.)
50. It can be used without a mouse: Tab and Shift+Tab move through everything on a page, the arrow keys move through menus and lists, Enter chooses, and Escape closes. (What's New.)

### Receipts

51. A receipt can be read from a phone photo, a screenshot, a scan or a PDF, printed or handwritten. (Receipt scanning page.)
52. It reads the vendor, the date, each line item, the tax and the total, and the user checks it before saving. (Receipt scanning page.)
53. The original image stays attached to the expense. (Receipt scanning page.)
54. Receipts saved as TIFF files by an office scanner are accepted, and a scan of several pages stays together as one receipt. (What's New.)

### Bringing data in

55. Bank statements import as CSV, Excel or PDF. Each line is pre-filled and nothing is saved until the user confirms it. (Bank statement import page.)
56. Bank statements also import from the OFX, QFX and QBO download files most banks offer for Quicken and QuickBooks, and from a photo or scan of a paper statement in JPG, PNG, WebP, HEIC or TIFF. (What's New.)
57. Statement lines can be matched against entries already in the books, so they are not duplicated. (Bank statement import page.)
58. Spreadsheets import from Excel or CSV. It works out which column is which and shows what it will create before saving. (Spreadsheet import page.)
59. It also takes LibreOffice and Google Sheets files (.ods), Excel files with macros (.xlsm), tab-separated text files, and the .xls files many banks make with "Export to Excel". (What's New.)
60. Customers, products, expenses, revenue and invoices can all be imported from spreadsheets. (Spreadsheet import page.)
61. There is a screen for bringing books over from QuickBooks Online or Desktop. It says which reports to export, then takes them all at once. (What's New.)

### Stock and rentals

62. Stock levels move as items are sold and restocked. (Inventory page.)
63. Stock can be kept in more than one location and moved between them. (Inventory page, What's New.)
64. A product can be stocked by weight, volume or another unit, including part units. (What's New.)
65. Each product can have a reorder point, and is flagged when stock falls to it. (Inventory page.)
66. A purchase order updates stock when it is marked received. (Inventory page.)
67. Rentals are shown on a calendar of what is reserved and what is free. (Rental page.)
68. A rental can be booked ahead as a reservation, and the same units cannot be promised twice. (What's New.)
69. A rental can carry a security deposit, which is returned in full, in part or not at all, and late or damage charges can be added. (Rental page, What's New.)

### Customers

70. Each customer has one record with contact details, purchase history and what they still owe. (Customer page.)

### Reports

71. The built-in statements are the Income Statement, Balance Sheet, Cash Flow Statement, General Ledger, AR Aging, Tax Summary and Sales by Product. (Report builder page.)
72. The statements are worked out from the transactions in the books, with no chart of accounts to set up. The Balance Sheet shows cash, money owed on unpaid invoices and stock on hand as assets, purchase orders not yet received, sales tax owed and deposits held as liabilities, and the difference as retained earnings. (Report generator documentation, How Numbers Are Calculated.)
73. Reports can be laid out by the user and saved as templates. (Report builder page.)
74. Reports export as a PDF, or as a PNG or JPEG image. (Report builder page.)
75. The year can be sent to an accountant in one go: the main statements as PDFs, every transaction as a spreadsheet, and the receipts. (What's New.)

### Forecasting, on Premium

76. It projects revenue, expenses and net cash flow from the history already in the books. (Forecasting page.)
77. Each projection comes with a confidence range. (Forecasting page.)
78. It detects seasonal patterns and allows for them. (Forecasting page.)

### Payroll, on Premium with payroll, Canada, the US, India, Ireland, Singapore and South Africa

79. In Canada, it works out CPP, EI and income tax for every province and territory. In the US, it works out federal income tax, Social Security, Medicare, and state and local taxes for all 50 states and DC. In India, it works out PF, ESI, Professional Tax, Labour Welfare Fund and TDS on salaries from the 2026-27 tax year. In Ireland, it works out income tax (PAYE) from each employee's Revenue Payroll Notification, USC, PRSI and MyFutureFund auto-enrolment contributions. In Singapore, it works out CPF for citizens and permanent residents, with lower rates in a permanent resident's first two years, the Skills Development Levy and the CDAC, ECF, MBMF and SINDA funds. In South Africa, it works out PAYE, UIF, SDL and the Employment Tax Incentive. (Payroll page, payroll docs.)
80. Quebec is handled through its own system: QPP, QPIP and Quebec income tax. (Payroll page.)
81. The rates come from the CRA's published payroll formulas, from Revenu Quebec for Quebec, and from the IRS and each state for the US. New rates are fetched when they take effect. (Payroll page.)
82. In Canada and the US, staff can be salaried or hourly, paid weekly, biweekly, semi-monthly or monthly, and mixed in one pay run. In India and Singapore, staff are paid monthly. In Ireland, they are paid weekly, fortnightly, four-weekly or monthly. In South Africa, they are paid weekly, fortnightly or monthly. (Payroll page, payroll docs.)
83. In Canada, it produces pay stubs, T4 slips and the T4 summary, the file the CRA accepts, an RL-1 worksheet for Quebec, and the Record of Employment file for ROE Web. In the US, it produces pay stubs, W-2s, the file the SSA accepts, and worksheets for Form 941, Form 940 and state returns. In India, it produces Form V payslips, the EPFO ECR file, the ESIC file and the Form 138 quarterly TDS file, and works out bonus, gratuity and full and final settlement. In Ireland, it produces payslips, the RPN request files, the payroll submission file to upload in ROS on or before each pay date, and the MyFutureFund contribution file for the employer portal. In Singapore, it produces itemised payslips, the monthly CPF EZPay file, the IR8A file and Appendix 8A at year end, and says when a leaver who isn't a citizen needs IR21 tax clearance. In South Africa, it produces payslips, the EMP201 figures, the UIF declaration file, the EMP501 check, the e@syFile import file, IRP5 and IT3(a) certificates, the UI-19 and a certificate of service for leavers, and the COIDA figures. (Payroll page, payroll docs.)
84. The company's country decides which payroll it runs: a Canadian company runs Canadian payroll, a US company runs US payroll, and the same goes for India, Ireland, Singapore and South Africa. One company file cannot pay staff in another country. (Payroll page, payroll docs.)
85. It does not file anything or send money to the CRA, the IRS, a state or any other tax agency. It prepares the figures and the files, and the user uploads them and pays. (Payroll page.)
86. Premium with payroll is one price, not a charge per employee or per pay run. (Payroll page.)

### Connecting other things

87. A Stripe account can be connected with a read-only key. Sales import with their product, customer, tax and discount filled in, and Stripe's fees are tracked. (Stripe integration page.)
88. The API lets a store, a booking system or an in-house tool send sales, expenses, customers and suppliers into the books. Everything is reviewed before it is imported. It is on Premium. (API integration page, `config/plans.json`.)
89. Invoice payments by card go through the business's own Stripe or Square account. (Site code: these are the two providers the payment portal accepts.)

## Free tools on the website, with nothing to install

90. An invoice generator, an estimate generator and a purchase order generator.
91. A receipt scanner.
92. Invoice templates.
93. A profit analyzer.
94. Calculators: break-even, hourly rate, markup and margin, late fees, mileage deduction, self-employed tax, Etsy fees, and pricing calculators for crafts, candles, soap, cakes, tumblers and craft fairs.

(Each of these is a page on the site, listed in `site_pages`. Link to the page itself, through a tracked link.)

## Who it is for

95. The site has pages written for contractors, landscapers, cleaning companies, auto detailing, repair shops, resellers, rental businesses, local wholesalers, software companies and solo operators. (The `for-...` pages. Link to the one that fits.)

## Getting help

96. There is written documentation on the site. (Documentation pages.)
97. There is a community forum for reporting problems, suggesting features and sharing tips. (Community page.)

## The affiliate program

98. There is an affiliate program: people who refer customers earn a share of what those customers pay for Premium. Its commission rate, how many months it runs, what referred customers get, and the free Premium affiliates get are on `https://argorobots.com/affiliates/`. Read them from that page every time; they are not given here because they are set on the server and change. (Affiliates page.)
99. There is a page for bookkeepers, accountants and tax preparers at `https://argorobots.com/affiliates/accountants/`. (Accountants page.)
100. Joining is free, applications are reviewed by hand, and commission is paid by PayPal in Canadian dollars after a hold that covers the refund window. (Affiliates page.)
101. The year can be sent to an accountant as one zip file or by email: the Income Statement, Balance Sheet, Cash Flow Statement, General Ledger and Tax Summary as PDFs, every revenue, expense, invoice and payment in one spreadsheet, and the receipt files. The accountant does not need Argo Books to open any of it. (Send to Accountant documentation.)
102. There is no shared or online access to a client's books. The company file stays on the client's computer, and the accountant works from what the client sends. (Accountants page, Send to Accountant documentation.)
103. Evan gives Premium access to a writer or creator who wants to try Argo Books before telling their audience about it. (The owner's own outreach emails to creators.)

## On the site, but do not repeat

These appear on the site. They are either figures that should not be quoted as promises, or wording that is stronger than what is true. Leave them out.

- Any accuracy percentage for receipt scanning or for forecasts.
- That data or a file "never leaves your computer". Reading a receipt, a spreadsheet or a bank statement with AI sends that document to be read. Say that the company file stays on the computer, which is true.
- That invoices can be paid through PayPal. The invoicing page says so, but only Stripe and Square can be connected for invoice payments.
- That spreadsheet imports are unlimited on Premium. Use the limit in `plans_and_prices`.
- That the encryption is "the same standard used by banks".

## Never say

- That Argo Books is the only, the first, the best or the number one anything.
- How many users or customers there are, or anything about reviews or ratings.
- That payroll works outside Canada, the US, India, Ireland, Singapore and South Africa, that one company can pay staff in more than one of those countries, or that Argo Books files with the CRA, the IRS, a state or any other tax agency or pays them for you.
- That using it makes anyone compliant with tax law. Do not give tax or legal advice in Argo Books' name.
- That it connects to a bank. It does not: it reads statement files.
- That it does double-entry accounting, has a chart of accounts, or lets accounts be set up for assets, liabilities or equity. It works from transactions.
- That loans, equipment or other long-term assets, or money the owner puts in or takes out, show on the Balance Sheet. They are not recorded.
- That it has a mobile app, or a web version of the full product. It is a desktop app. The free tools on the website are separate from it.
- That it is in the Mac App Store or on Flathub. Of the app stores, it is in the Microsoft Store only.
- Anything about a named competitor in your own words. The site has comparison pages under `/compare/`. Link to the page and let it speak; do not restate its figures.
- Anything about what is coming next. Only what has shipped.
- An affiliate commission rate, period or customer offer that you did not read from the live affiliates page in the same run, or any promise of what an affiliate will earn.
