<?php
require_once __DIR__ . '/../../../resources/icons.php';
$pageTitle = 'Mileage Log';
$pageDescription = 'Log your business trips, work out how much of your vehicle use is for business, and export the log as a PDF for your accountant.';
$currentPage = 'mileage-log';
$pageCategory = 'features';

include __DIR__ . '/../../docs-header.php';
?>

        <div class="docs-content">
            <p>If you drive for your business, you can deduct only the business share of your vehicle, and the tax agencies expect a log to back that share up. The Mileage page keeps that log. You add a trip each time you drive for the business, enter your odometer readings once a year, and Argo Books works out your business use. If staff drive their own car for work, Argo Books works out what you owe them and helps you pay it back. The log is free on every plan.</p>

            <p>The page counts miles for companies in the US and kilometres for everyone else. You can keep several cars, and each trip records who drove.</p>

            <h2>Adding a Trip</h2>
            <ol class="steps-list">
                <li>Click "Mileage" in the navigation menu, under Expenses</li>
                <li>Pick the year from the year list in the toolbar above the trips table. The page reopens on the year you picked last</li>
                <li>Click "Add Trip"</li>
                <li>Fill in the "Date", "Where to", "Purpose" and "Distance". The date starts as today</li>
                <li>If you have two or more cars, pick the "Car". It starts as the car of your last trip</li>
                <li>Pick the "Driver": "You", one of your employees, or "Someone else" with their name</li>
                <li>Save the trip</li>
            </ol>
            <p>The date, where to, purpose and distance are required, and the distance must be more than zero. Your trips are listed with the newest first. Use the search box to find a trip by where it went, its purpose, its car or its driver, and use the edit and delete buttons on a row to change it. Deleting a trip asks you first. Each change can be undone, and it is listed under "Mileage" in Version History.</p>

            <h2>Cars</h2>
            <p>Click "Cars" in the toolbar to see every car and add, edit or delete one. Each car is one of two kinds:</p>
            <ul>
                <li><strong>The business's:</strong> Its trips count toward your business use. Enter its odometer readings for the year</li>
                <li><strong>Someone else's, paid back per km:</strong> A car that belongs to an employee, or to someone not on your payroll. Its trips never count toward your business use. You pay the owner back for them instead</li>
            </ul>
            <p>For a business car, enter the odometer at the start and at the end of the year. If you got or sold the car during the year, use the reading on that day. Your total distance for the year is the end reading less the start reading. For someone else's car, pick the person in "Paid to", or pick "Someone not on payroll" and type their name.</p>
            <p>The Cars window warns you when the end reading is not higher than the start, or when a car's trips add up to more than its readings show. A car with trips cannot be deleted, and its kind cannot change. Each change can be undone.</p>

            <h2>Business Use</h2>
            <p>Three cards at the top of the page show the year at a glance:</p>
            <ul>
                <li><strong>Business km</strong> (or "Business miles"): The total of the trips in your business cars</li>
                <li><strong>Total km</strong> (or "Total miles"): The distance from your business cars' odometer readings</li>
                <li><strong>Business use:</strong> Your business distance as a percentage of your total distance</li>
            </ul>
            <p>Business use needs both odometer readings. Until you enter them, the total and the percentage show a dash, with the hint "Add the odometer readings in Cars." If your trips add up to more than the odometer readings show, there is no percentage. Open Cars to check your readings and your trips.</p>
            <p>With more than one business car, the business use combines all of them. Your business use is applied to your vehicle categories and vehicle assets, and to vehicle loan interest and vehicle leasing. Business parking, and parking and tolls on Schedule C, are added at their full amount.</p>

            <h2>Paying Staff Back for Driving Their Own Car</h2>
            <p>When someone drives their own car for your business, add the trip in their car and Argo Books works out what you owe them. A fourth card, "Owed for mileage", shows the total and how many people are owed. Each trip shows "Owed" or "Paid" after its distance. You can pay it back in two ways, and whichever happens first marks the trips as paid, so nobody is paid twice.</p>

            <h3>Pay Back</h3>
            <ol class="steps-list">
                <li>Click "Pay back" in the toolbar</li>
                <li>Pick the person to see their trips and the total</li>
                <li>Check the payment date. Trips dated after it stay owed</li>
                <li>Click "Record payment"</li>
            </ol>
            <p>The payment is saved as an expense named "Mileage paid back", and its trips are marked as paid. Anyone can be paid this way, including employees. Each trip is paid at the CRA's and IRS's rates, kept up to date, for the date of the trip. If your company is outside Canada and the US, you type your own rate the first time. If a trip is in a year Argo Books has no rate for yet, it says "There's no rate for 2027 yet." and leaves that trip out. You can undo a payment, which puts its trips back to owed.</p>

            <h3>On the Paycheque</h3>
            <p>If the person is on your Argo Books payroll, their owed trips show on their pay run as "Mileage (tax-free)", with a box you can untick. The amount is added to what they take home. It is not added to their wages, so it does not change their deductions, remittances or tax slips. It is also shown on their pay stub. When you approve the pay run, those trips are marked as paid. Payroll needs Premium, but Pay back does not.</p>
            <p>A paid trip cannot be deleted, and its car, date and distance are locked. To change one, delete the payment or void the pay run first, and the trip is owed again.</p>

            <h2>Adding Trips From Your Phone</h2>
            <p>The Argo Books phone app can add a trip too, so you can log it right after you drive.</p>
            <ol class="steps-list">
                <li>Open the app and tap the round button in the middle to open the capture screen, then tap "Add trip"</li>
                <li>Fill in the date, where to, purpose and distance, in the same unit as your computer</li>
                <li>Tap "Save"</li>
            </ol>
            <p>The trip reaches your computer the same way your receipts do, and it is added once even if it is sent twice. It is added to your main business car with you as the driver, and you can change it on your computer. If your phone is offline, it says "Saved. It will be sent when you're online." and sends the trip when you are back online. The phone shows "Trip added." when the trip is sent straight away.</p>
            <p>The "Add trip" button appears only when Argo Books on your computer is up to date. If your computer has an older Argo Books, the phone says "Waiting for Argo Books on your computer to update." Update Argo Books on your computer and the trip is sent then.</p>

            <h2>Exporting the Log</h2>
            <p>Click "Export PDF" to save the year's log as Mileage-2026.pdf, with the year in the name. It holds your company name, then each business car's odometer readings, total and business distance and business use, and your combined business use. Every trip follows by date with its car, driver, where to, purpose and distance, and a total. Trips in someone else's car are listed for each person, with the amount and whether it is paid or owed. Give it to your accountant, or keep it in case the CRA or IRS asks for it.</p>
            <p>Your trips are also saved on the "Trips" sheet, with their car, driver and whether they are paid, when you export your data to a spreadsheet.</p>

            <h2>In Your Tax Return Summary</h2>
            <p>The <a class="link" href="tax-return-summary.php">Tax Return Summary</a> uses your log for the vehicle share:</p>
            <ul>
                <li>When the year has a business use, the vehicle box shows the percentage "from your mileage log" in place of the box you would type in, so you do not type it yourself. With two or more business cars, it combines all of them. That share applies to your vehicle categories, vehicle assets, vehicle loan interest and vehicle leasing. An "Open Mileage" link shows whenever the year has trips and takes you to the page</li>
                <li>The vehicle line shows your distances, for example "8,420 of 11,200 km for business (75.2%)". Form T2125 and Schedule C ask for these</li>
                <li>Mileage you pay back to staff counts in full. It is not cut down by your business use</li>
                <li>If the year has trips but no odometer readings, the typed box is used, and a note asks you to add the readings on the Mileage page</li>
                <li>If your trips add up to more than the odometer readings show, you cannot download the PDF until you fix the log</li>
            </ul>

            <h3>The Standard Mileage Rate (US)</h3>
            <p>If you file a Schedule C, you can claim the IRS standard mileage rate instead of your actual car costs. Tick "Use the standard mileage rate" in the business use box. Line 9 then becomes the business miles of your business cars times the IRS's rate for the date of each trip, plus your parking and tolls.</p>
            <table>
                <thead>
                    <tr><th>Trips dated</th><th>Rate per mile</th></tr>
                </thead>
                <tbody>
                    <tr><td>2024</td><td>67&cent;</td></tr>
                    <tr><td>2025</td><td>70&cent;</td></tr>
                    <tr><td>January 1 to June 30, 2026</td><td>72.5&cent;</td></tr>
                    <tr><td>From July 1, 2026</td><td>76&cent;</td></tr>
                </tbody>
            </table>
            <ul>
                <li>The standard mileage rate replaces your actual car costs, lease payments and the car's depreciation. Vehicle loan interest stays at your business share</li>
                <li>You can use the standard mileage rate for a vehicle only if you used it in the first year you drove that vehicle for business</li>
                <li>You need trips in the year. If there are none, Argo Books asks you to log them first</li>
                <li>If a trip is dated in a year Argo Books has no rate for, turn the standard mileage rate off or update Argo Books</li>
            </ul>

            <h2>What It Does Not Do</h2>
            <ul>
                <li>It does not track your trips with GPS. You add each one</li>
                <li>It does not keep personal trips. Your personal distance is your total distance less your business trips</li>
                <li>It does not pay a flat monthly car allowance. It pays back per distance driven</li>
                <li>It does not pay back part of what someone is owed. A payment covers all of that person's owed trips up to its date</li>
                <li>The phone adds trips but does not show or change them</li>
            </ul>

            <div class="page-navigation">
                <a href="tax-return-summary.php" class="nav-button prev">
                    <span class="nav-label">Previous</span>
                    <span class="nav-title">&larr; Tax Return Summary</span>
                </a>
                <a href="bank-statement-import.php" class="nav-button next">
                    <span class="nav-label">Next</span>
                    <span class="nav-title">Bank Statement Import &rarr;</span>
                </a>
            </div>
        </div>

<?php include __DIR__ . '/../../docs-footer.php'; ?>
