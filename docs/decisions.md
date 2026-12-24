# Design decisions

## 1. Lock the product row during a sale

Two orders can ask for the last item at the same moment. `SELECT ... FOR UPDATE` makes the second one wait and then read the new quantity.

- **Cost:** sales of the same product run one after another. Other products are not affected.
- **Also:** products in an order are always locked in the same sequence, so two orders cannot block each other forever. The database refuses a quantity below zero as a second check.

## 2. An order is all or nothing

If one line is not in stock, no line is sold and the shop gets a 409. Selling part of an order would need rules for part deliveries, which this project does not have.

## 3. An order number counts once per shop

Shops send an order again when they do not get an answer. The order number is unique per shop, so a repeat changes nothing. A hash of the lines shows if the "same" order came back with other content. That is an error, not a repeat.

## 4. Save the shop update in the same transaction as the sale

Calling the shop during the sale would make every sale as slow and as fragile as the slowest shop. Sending after the commit could lose the update if the program stops in between. So each stock change saves a job in the same transaction, and a worker sends it later.

- **Cost:** a shop can be behind for a short time. An order for stock that is already gone gets a 409.

## 5. Send the total, not the change

The worker sends "7 left", not "2 sold". Sending a total twice does no harm, and ten quick sales need only one message.

## 6. No database lock while waiting for a shop

A worker takes a job for 60 seconds, commits, and only then calls the shop. If the worker stops, another one can take the job after that time. Each job has a version number, so a sale made during the call is not lost.

## 7. The login limit counts by email

It stops guessing against one account and needs no extra service.

- **Cost:** someone can lock another person out for 15 minutes on purpose. Before using this on the internet, add a limit per network address as well.

## 8. No framework

The project is small and shows how the parts work. For a larger team I would choose a framework for routing, validation and login.
