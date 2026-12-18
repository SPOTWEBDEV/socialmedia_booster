# How the site's profit (gain) is calculated

## The one rule

**Gain = what the customer paid  -  what the supplier charged us.**

It is worked out **once, when the order is placed**, and saved with the order in **naira and dollars together**, along with the exchange rate used that day. It is never converted again. If the rate moves tomorrow, an old order still shows the same naira gain and the same dollar gain it had when it was sold.

You can see it in **Admin > Orders** (a *Gain* column on the Boost, Accounts and Numbers tabs, plus a *Total gain* card on each) and in **Admin > Dashboard** (*Gain so far*). A **~** in front of an amount means an estimate (see "Orders placed before gain tracking").

---

## 1. Boosting (followers, likes, views)

```
provider price   = quantity / 1,000  x  the provider's rate (per 1,000)
site fee (gain)  = quantity / 1,000  x  Site order price
customer pays    = provider price + site fee
```

**Site order price is the site's gain for boosting.** It is a flat amount in **US dollars per 1,000 units** (default `0.7`, meaning $0.70 per 1,000). It is **not a percentage and not naira.** You set it on **Admin > Dashboard** (the pricing form, now labelled "Boosting gain per 1,000 units (US dollars)").

Example, with the provider charging $2.50 per 1,000 and a Site order price of $0.70:

| | |
|---|---|
| Order | 5,000 followers |
| Provider price | 5 x $2.50 = **$12.50** |
| Site fee | 5 x $0.70 = **$3.50** |
| Customer pays | **$16.00** |
| **Gain** | **$3.50** = **N4,725** at N1,350 per $1 |

Because the fee is flat, the *percentage* margin is bigger on cheap services and smaller on expensive ones. Boosting prices are treated as US dollars (as the rest of the site already does); check your provider's currency on the dashboard balance box.

## 2. Accounts

```
customer price = supplier's naira price + markup %   (then rounded UP to the next N10)
gain           = customer price - supplier's naira price     (exact, in naira)
```

The **Accounts markup** is a **percentage of the supplier's naira price** (default 30%), set on **Admin > Dashboard > Profit on accounts and virtual numbers**.

| | |
|---|---|
| Supplier price | N7,000 |
| + 30% | N9,100 (already a multiple of N10) |
| **Gain** | **N2,100** = about **$1.56** at N1,350 |

A 30% *markup* is a 23% *margin* (N2,100 of N9,100). If the supplier ever bills a different amount from the one listed, the gain follows what they **actually billed**. If an order fails and the customer is refunded, it counts for nothing.

## 3. Virtual numbers

```
supplier cost  = SMS-Man's price  x  SMSMAN_USD_PER_UNIT          (their price turned into dollars)
customer price = cost + markup %, never below the minimum price, rounded UP to the next N10
gain           = customer price - supplier cost
```

The **Numbers markup** is a **percentage** (default 50%) and the **Numbers minimum price** is in **US dollars** (default $0.20). Both are set on the same dashboard card.

| | |
|---|---|
| SMS-Man's price | $1.50 |
| + 50% | $2.25 = N3,037.50 |
| Rounded up | **N3,040** (what the customer pays) |
| Cost at N1,350 | N2,025 |
| **Gain** | about **N1,015** (about **$0.75**) |

**A number only earns its gain when the code arrives.** If the customer cancels, or no code arrives and the number expires, the customer is refunded in full and SMS-Man refunds us, so that number earns **nothing** (and does not appear in the totals).

## 4. Why two currencies, and what the exchange rate does

- Every price in the system is **stored in dollars** (wallets included). Customers can *see* naira or dollars.
- **Accounts** are priced in naira first, so their **naira gain never moves**; the dollar figure is saved using that day's rate.
- **Boosting and numbers** are priced in dollars first, so their **dollar gain is fixed** and the naira figure is the dollar gain at that day's rate.
- Either way, both numbers are **frozen at purchase**. Changing the rate (by hand or by the daily update) only affects *new* orders.

## 5. Where every setting lives, and its unit

| Setting | Where | Unit | Default |
|---|---|---|---|
| Boosting gain (Site order price) | Dashboard > pricing form | **US dollars per 1,000 units** | 0.7 |
| Accounts markup | Dashboard > Profit card | **%** of the supplier's naira price | 30 |
| Numbers markup | Dashboard > Profit card | **%** of SMS-Man's price | 50 |
| Numbers minimum price | Dashboard > Profit card | **US dollars** | 0.20 |
| Exchange rate | Dashboard > Exchange rate | **naira per $1** | daily auto-update |
| Rounding of account and number prices | fixed in code | next **N10** | |

Changing a markup only changes prices from then on. Orders already sold keep the gain they were sold with. (The accounts and numbers markups can still be set in `.env`; a value saved on the dashboard wins.)

## 6. Orders placed before gain tracking

When migration `007_profit_tracking.sql` is run, past **boosting** and **account** orders are filled in automatically:
- the **dollar gain is exact** (what was paid minus the provider/supplier cost already stored with the order);
- the **naira figure is an estimate** at the rate on the day you run the migration, so it is shown with a **~**.

Virtual numbers bought before the migration are left blank (shown as a dash).

## 7. What the gain figure does *not* include

Be aware of what is outside this per-order number:
- **Payment fees** charged on deposits (card or bank gateway).
- **Provider refunds** for boosting orders that were cancelled or only partly delivered. The gain is the *expected* gain from the provider's listed price when the order was placed.
- **Manual refunds** you give a customer by hand.
- **Exchange-rate movement on wallet money.** Wallets are held in dollars. If a customer deposits naira at one rate and spends it when the rate is different, the wallet's naira worth changes. That is a currency effect on balances, separate from each order's gain.
- Your own running costs.
