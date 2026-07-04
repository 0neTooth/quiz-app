const express = require("express");
const http = require("http");
const { Server } = require("socket.io");

const app = express();

app.use(express.json());

const server = http.createServer(app);

const io = new Server(server, {
    cors: {
        origin: "*"
    }
});

function normalizeRoom(roomCode) {
    return String(roomCode || "").trim().toUpperCase();
}

function emitToRoom(req, res, eventName, payloadBuilder = null) {
    const room = normalizeRoom(req.body.room);

    if (!room) {
        return res.status(400).json({
            success: false,
            error: "room is required"
        });
    }

    const payload = payloadBuilder ? payloadBuilder(req.body) : {};

    io.to(room).emit(eventName, payload);

    return res.json({
        success: true
    });
}

app.post("/quizStarted", (req, res) => {
    return emitToRoom(req, res, "quizStarted");
});

app.post("/questionChanged", (req, res) => {
    return emitToRoom(req, res, "questionChanged", (body) => ({
        questionOrder: Number(body.questionOrder || 0),
        questionIndex: Number(body.questionIndex || 0)
    }));
});

app.post("/questionClosed", (req, res) => {
    return emitToRoom(req, res, "questionClosed");
});

app.post("/quizFinished", (req, res) => {
    return emitToRoom(req, res, "quizFinished");
});

app.post("/participantJoined", (req, res) => {
    return emitToRoom(req, res, "participantJoined");
});

io.on("connection", (socket) => {
    socket.on("joinRoom", (roomCode) => {
        const room = normalizeRoom(roomCode);

        if (!room) {
            return;
        }

        socket.join(room);

        socket.emit("roomJoined", {
            room
        });
    });

    socket.on("forceSubmitAnswers", (data) => {
        const room = normalizeRoom(data?.room);
        const reason = String(data?.reason || "host_action");

        if (!room) {
            return;
        }

        io.to(room).emit("forceSubmitAnswer", {
            reason
        });
    });
});

const port = process.env.PORT || 3001;

server.listen(port, () => {
    console.log("Socket server started on port " + port);
});